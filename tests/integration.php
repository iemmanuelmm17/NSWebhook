<?php

/**
 * Integration test harness for the NSWebhook portal.
 *
 * Boots the application bootstrap (autoloader + session), installs a mocked
 * NetSapiens HTTP transport, then includes public/index.php with a scripted
 * request. Prints the captured response plus session meta for the runner
 * (tests/run.sh) to assert on.
 *
 * Usage: php tests/integration.php <scenario>
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$scenario = $argv[1] ?? '';
if ($scenario === '') {
    fwrite(STDERR, "usage: php tests/integration.php <scenario>\n");
    exit(2);
}

// ---------------------------------------------------------------------------
// Environment + application bootstrap (registers the autoloader, starts the
// session). public/index.php will require it again — safely, it is idempotent.
// ---------------------------------------------------------------------------

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_POST = [];

session_id('test-' . $scenario);
require dirname(__DIR__) . '/src/bootstrap.php';

// ---------------------------------------------------------------------------
// Mocked NetSapiens API responses
// ---------------------------------------------------------------------------

$fakeSubscription = [
    'id'                             => 'abc123def456',
    'model'                          => 'call',
    'post-url'                       => 'https://webhook.example.com/event',
    'subscription-geo-support'       => 'yes',
    'user-scope'                     => 'Super User',
    'reseller'                       => '*',
    'domain'                         => '*',
    'user'                           => '*',
    'subscription-creation-datetime' => '2026-11-02 10:15:00',
    'subscription-expires-datetime'  => '2046-11-02 10:15:00',
    'preferred-server'               => 'core1.example.com',
    'current-active-server'          => 'core1.example.com',
    'status'                         => 'active',
    'error-count'                    => 2,
    'posts-count'                    => 42,
];

$fakeSubscriptionTwo = [
    'id'                             => 'zz99887766',
    'model'                          => 'cdr',
    'post-url'                       => 'https://webhook.example.com/cdr',
    'subscription-geo-support'       => 'no',
    'user-scope'                     => 'Office Manager',
    'reseller'                       => 'res1',
    'domain'                         => 'acme.example.com',
    'user'                           => 'agent1@acme.example.com',
    'subscription-creation-datetime' => '2026-12-01 08:00:00',
    'subscription-expires-datetime'  => '2027-12-01 08:00:00',
    'preferred-server'               => '',
    'current-active-server'          => '',
    'status'                         => 'error',
    'error-count'                    => 7,
    'posts-count'                    => 15,
];

$failAuth = $scenario === 'login-fail';
$emptyList = $scenario === 'list-empty';
$failCreate = $scenario === 'create-api-fail';
$rejectPut = $scenario === 'update-api-reject';

// The API accepts exactly these fields — the mock rejects anything else so
// payload regressions fail the suite. Create: the five-field spec (scope in
// the body). Update: the official PUT schema (model, post-url, geo).
$createSpecFields = ['model', 'post-url', 'subscription-geo-support', 'domain', 'user'];
$updateSpecFields = ['model', 'post-url', 'subscription-geo-support'];
$specMismatch = static function (array $sent, array $fields): ?string {
    $extra = array_values(array_diff(array_keys($sent), $fields));
    if ($extra !== []) {
        return 'unexpected fields: ' . implode(', ', $extra);
    }
    $missing = array_values(array_diff($fields, array_keys($sent)));
    if ($missing !== []) {
        return 'missing fields: ' . implode(', ', $missing);
    }
    if (($sent['subscription-geo-support'] ?? '') !== 'yes') {
        return 'subscription-geo-support must be yes';
    }

    return null;
};

HttpClient::$testTransport = static function (string $method, string $url, ?string $body, array $headers) use ($failAuth, $emptyList, $failCreate, $rejectPut, $specMismatch, $createSpecFields, $updateSpecFields, $fakeSubscription, $fakeSubscriptionTwo): array {
    $json = static fn (array $data, int $status = 200): array => [
        'status' => $status,
        'body'   => (string) json_encode($data),
        'json'   => $data,
    ];

    // --- OAuth token endpoint --------------------------------------------
    if (str_ends_with($url, '/ns-api/v2/tokens')) {
        if ($failAuth) {
            return $json(['code' => 401, 'message' => 'Invalid username or password supplied.'], 401);
        }

        $grant = json_decode((string) $body, true) ?: [];

        return $json([
            'access_token'  => $grant['grant_type'] === 'refresh_token'
                ? 'refreshed-access-token'
                : 'mock-access-token',
            'refresh_token' => $grant['grant_type'] === 'refresh_token'
                ? 'refreshed-refresh-token'
                : 'mock-refresh-token',
            'expires_in'    => 3600,
            'token_type'    => 'Bearer',
            'username'      => 'test@domain.example',
            'displayName'   => 'Test User',
            'scope'         => 'Super User',
            'domain'        => '*',
            'uid'           => 'test@domain.example',
            'login'         => 'test@domain.example',
            'client_id'     => 'mock-client',
        ]);
    }

    // --- Subscriptions ----------------------------------------------------
    if (preg_match('#/ns-api/v2/subscriptions$#', $url) === 1) {
        if ($method === 'POST') {
            $sent = json_decode((string) $body, true) ?: [];
            $mismatch = $specMismatch($sent, $createSpecFields);
            if ($mismatch !== null) {
                return $json(['code' => 400, 'message' => 'Payload mismatch — ' . $mismatch], 400);
            }

            if ($failCreate) {
                return $json([
                    'code'    => 400,
                    'message' => 'A subscription for this model and URL already exists.',
                ], 400);
            }

            return $json(['id' => 'newsub999', 'status' => 'pending'] + $sent);
        }

        return $json($emptyList ? [] : [$fakeSubscription, $fakeSubscriptionTwo]);
    }

    if (preg_match('#/ns-api/v2/subscriptions/([^/]+)$#', $url, $m) !== 1) {
        return $json(['code' => 404, 'message' => 'No route for ' . $url], 404);
    }

    $id = rawurldecode($m[1]);
    if ($id !== trim($id)) {
        // Guards the %20 trailing-space bug: whitespace must never reach the API.
        return $json(['code' => 404, 'message' => 'Subscription id contains whitespace'], 404);
    }
    $known = $id === $fakeSubscription['id'] || $id === $fakeSubscriptionTwo['id'] || $id === 'newsub999';
    if (!$known) {
        return $json(['code' => 404, 'message' => 'Subscription not found'], 404);
    }

    $record = $id === $fakeSubscriptionTwo['id'] ? $fakeSubscriptionTwo : $fakeSubscription;

    if ($method === 'GET') {
        return $json($record + ['id' => $id]);
    }
    if ($method === 'PUT') {
        $sent = json_decode((string) $body, true) ?: [];
        $mismatch = $specMismatch($sent, $updateSpecFields);
        if ($mismatch !== null) {
            return $json(['code' => 400, 'message' => 'Payload mismatch — ' . $mismatch], 400);
        }

        if ($rejectPut) {
            // Failure hidden inside a 2xx body — must NOT show "updated".
            return $json([
                'code'    => 400,
                'message' => 'The API rejected this update for your scope.',
            ], 202);
        }

        return $json(['code' => 202, 'message' => 'Subscription updated'], 202);
    }
    if ($method === 'DELETE') {
        return $json(['code' => 202, 'message' => 'Subscription deleted'], 202);
    }

    return $json(['code' => 405, 'message' => 'Method not allowed'], 405);
};

// ---------------------------------------------------------------------------
// Scripted request
// ---------------------------------------------------------------------------

$csrf = Session::csrf();

$authedScenarios = [
    'list', 'list-empty', 'show', 'create-form', 'create-form-office', 'create-form-super',
    'create-valid', 'create-invalid', 'update-ok', 'delete-ok',
    'csrf-fail', 'expired-token', 'logout', 'docs', 'logs', 'logs-office',
    'create-api-fail', 'update-api-reject', 'delete-space-id',
    'edit-form-blocked-office', 'edit-blocked-office', 'list-office',
    'request-delete-office',
    'approvals-page', 'approvals-approve', 'approvals-reject', 'approvals-office',
];
if (in_array($scenario, $authedScenarios, true)) {
    $_SESSION['_ns_auth'] = [
        'access_token'  => 'mock-access-token',
        'refresh_token' => 'mock-refresh-token',
        'expires_at'    => time() + 3600,
        'user'          => [
            'username'     => 'test@domain.example',
            'login'        => 'test@domain.example',
            'display_name' => 'Test User',
            'email'        => 'test@example.com',
            'scope'        => 'Super User',
            'domain'       => '*',
            'territory'    => '*',
            'uid'          => 'test@domain.example',
        ],
    ];
}

switch ($scenario) {
    case 'login-page':
        $_SERVER['REQUEST_URI'] = '/login';
        break;

    case 'login-success':
    case 'login-fail':
        $_SERVER['REQUEST_URI'] = '/login';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf, 'username' => 'test@domain.example', 'password' => 'secret'];
        break;

    case 'list':
    case 'list-empty':
        $_SERVER['REQUEST_URI'] = '/';
        break;

    case 'show':
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456';
        break;

    case 'create-form':
    case 'create-form-super':
        $_SERVER['REQUEST_URI'] = '/subscriptions/create';
        break;

    case 'create-form-office':
        // Office Manager tokens hide reseller/domain and pin them to the
        // domain carried on the token. Login also sets the approval-notice
        // flag — the modal must render for this scope.
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SESSION['approval_notice'] = true;
        $_SERVER['REQUEST_URI'] = '/subscriptions/create';
        break;

    case 'docs':
        $_SERVER['REQUEST_URI'] = '/docs';
        break;

    case 'logs':
        $_SERVER['REQUEST_URI'] = '/logs';
        break;

    case 'logs-office':
        // Non-super scopes must get a 403 and no Logs nav link.
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SERVER['REQUEST_URI'] = '/logs';
        break;

    case 'create-valid':
        $_SERVER['REQUEST_URI'] = '/subscriptions/create';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf'                         => $csrf,
            'model'                        => 'message',
            'post-url'                     => 'https://hooks.example.com/ns',
            'reseller'                     => '*',
            'domain'                       => 'acme.example.com',
            'user'                         => '',
        ];
        break;

    case 'create-invalid':
        $_SERVER['REQUEST_URI'] = '/subscriptions/create';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf'       => $csrf,
            'model'      => 'call',
            'post-url'   => 'not-a-url',
            'user-scope' => 'Super User',
        ];
        break;

    case 'create-api-fail':
        // The API rejects a valid-looking create; the error (with HTTP code
        // and the API's own message) must land in the activity log.
        $_SERVER['REQUEST_URI'] = '/subscriptions/create';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf'    => $csrf,
            'model'   => 'call',
            'post-url'=> 'https://hooks.example.com/duplicate',
            'domain'  => 'acme.example.com',
            'reseller'=> '*',
            'user'    => '*',
        ];
        break;

    case 'update-ok':
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456/edit';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf'                => $csrf,
            'model'               => 'call',
            'post-url'            => 'https://webhook.example.com/event-v2',
            'subscription-geo-support' => 'yes',
            'reset_errors'        => '1',
        ];
        break;

    case 'delete-ok':
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456/delete';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf];
        break;

    case 'update-api-reject':
        // The PUT answers 202 but its body carries code 400 — the app must
        // show the API's message and never claim "Subscription updated".
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456/edit';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf'     => $csrf,
            'model'    => 'call',
            'post-url' => 'https://webhook.example.com/event-v3',
        ];
        break;

    case 'delete-space-id':
        // The id arrives with a trailing %20 (as seen against the real API);
        // it must be trimmed before the DELETE URL is built.
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456%20/delete';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf];
        break;

    case 'edit-form-blocked-office':
        // Editing is Super User only — the GET form answers a friendly 403.
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456/edit';
        break;

    case 'edit-blocked-office':
        // The POST must 403 before touching the API or filing anything.
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SESSION['_ns_auth']['user']['username'] = '6001@1180.DynaCloud';
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456/edit';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'csrf'     => $csrf,
            'model'    => 'cdr',
            'post-url' => 'https://webhook.example.com/blocked-edit',
        ];
        break;

    case 'list-office':
        // Office Manager's list: delete stays (files a request), Edit is gone.
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SERVER['REQUEST_URI'] = '/';
        break;

    case 'request-delete-office':
        // Same for delete: approval request, subscription untouched.
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SESSION['_ns_auth']['user']['username'] = '6001@1180.DynaCloud';
        $_SERVER['REQUEST_URI'] = '/subscriptions/abc123def456/delete';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf];
        break;

    case 'approvals-page':
        $_SERVER['REQUEST_URI'] = '/approvals';
        break;

    case 'approvals-approve':
        // Office can no longer file update requests (edit is Super User
        // only), so seed a pending one when the suite has none. The PUT then
        // runs as Super User through the plain route (mock accepts it).
        $storeFile = dirname(__DIR__) . '/storage/approvals.json';
        $store = json_decode((string) @file_get_contents($storeFile), true);
        $store = is_array($store) ? $store : [];
        $target = null;
        foreach ($store as $r) {
            if (($r['status'] ?? '') === 'pending' && ($r['type'] ?? '') === 'update') {
                $target = $r; // file order → last match is the newest
            }
        }
        if ($target === null) {
            $target = [
                'type'             => 'update',
                'subscription_id'  => 'abc123def456',
                'model'            => 'call',
                'post-url'         => 'https://webhook.example.com/event',
                'domain'           => '*',
                'user'             => '*',
                'requested'        => [
                    'model'                    => 'cdr',
                    'post-url'                 => 'https://webhook.example.com/seeded-update',
                    'subscription-geo-support' => 'yes',
                ],
                'requester'        => '6001@1180.DynaCloud',
                'requester_domain' => '1180.DynaCloud',
                'id'               => 'apr-seededupdate01',
                'status'           => 'pending',
                'created_ts'       => gmdate('Y-m-d H:i:s'),
                'resolved_ts'      => '',
                'resolved_by'      => '',
            ];
            $store[] = $target;
            @file_put_contents(
                $storeFile,
                (string) json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            );
        }
        $_SERVER['REQUEST_URI'] = '/approvals/' . $target['id'] . '/approve';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf];
        break;

    case 'approvals-reject':
        $storeFile = dirname(__DIR__) . '/storage/approvals.json';
        $store = json_decode((string) @file_get_contents($storeFile), true);
        $target = null;
        foreach (is_array($store) ? $store : [] as $r) {
            if (($r['status'] ?? '') === 'pending' && ($r['type'] ?? '') === 'delete') {
                $target = $r;
            }
        }
        if ($target === null) {
            fwrite(STDERR, "no pending delete approval request in store\n");
            exit(2);
        }
        $_SERVER['REQUEST_URI'] = '/approvals/' . $target['id'] . '/reject';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf];
        break;

    case 'approvals-office':
        $_SESSION['_ns_auth']['user']['scope'] = 'Office Manager';
        $_SESSION['_ns_auth']['user']['domain'] = '1180.DynaCloud';
        $_SERVER['REQUEST_URI'] = '/approvals';
        break;

    case 'csrf-fail':
        $_SERVER['REQUEST_URI'] = '/subscriptions/create';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['model' => 'call', 'post-url' => 'https://x.example.com/hook'];
        break;

    case 'expired-token':
        $_SESSION['_ns_auth']['expires_at'] = time() - 10;
        $_SERVER['REQUEST_URI'] = '/';
        break;

    case 'logout':
        $_SERVER['REQUEST_URI'] = '/logout';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['csrf' => $csrf];
        break;

    case 'not-found':
        $_SERVER['REQUEST_URI'] = '/definitely/not/here';
        break;

    default:
        fwrite(STDERR, "unknown scenario: {$scenario}\n");
        exit(2);
}

// ---------------------------------------------------------------------------
// Run the front controller and report
// ---------------------------------------------------------------------------

ob_start();

register_shutdown_function(static function () use ($scenario): void {
    $output = ob_get_level() > 0 ? (string) ob_get_clean() : '';
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);

    echo "===OUT===\n";
    echo $output;
    echo "\n===META===\n";
    echo json_encode([
        'scenario'   => $scenario,
        'http'       => http_response_code(),
        'authed'     => isset($_SESSION['_ns_auth']),
        'access'     => $_SESSION['_ns_auth']['access_token'] ?? null,
        'flashes'    => $flashes,
        'output_len' => strlen($output),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
});

include dirname(__DIR__) . '/public/index.php';
