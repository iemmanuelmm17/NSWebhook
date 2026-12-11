<?php

declare(strict_types=1);

/** Webhook event-subscription screens: list, view, add, update, delete. */
final class SubscriptionController
{
    /** Event models accepted by the API. */
    private const MODELS = [
        'agent',
        'auditlog',
        'auditlog_lite',
        'call',
        'call_origid',
        'cdr',
        'message',
        'messagesession',
        'subscriber',
        'presence',
        'voicemail',
    ];

    /** Scope that may choose its own domain/reseller filters. */
    private const SUPER_USER_SCOPE = 'Super User';

    public function __construct(
        private readonly Auth $auth,
        private readonly NsApi $apiClient,
        private readonly Config $config,
    ) {
    }

    // ------------------------------------------------------------------
    // List / view
    // ------------------------------------------------------------------

    public function index(): void
    {
        $this->requireLogin();

        $subscriptions = $this->api(
            fn (string $token): array => $this->apiClient->listSubscriptions($token),
        );

        // Newest first; records without a timestamp sink to the bottom.
        usort($subscriptions, static function (array $a, array $b): int {
            $left = (string) ($a['subscription-creation-datetime'] ?? '');
            $right = (string) ($b['subscription-creation-datetime'] ?? '');

            return strcmp($right, $left);
        });

        $stats = ['total' => count($subscriptions), 'active' => 0, 'pending' => 0, 'error' => 0];
        foreach ($subscriptions as $row) {
            $status = strtolower((string) ($row['status'] ?? ''));
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
        }

        echo layout(
            view('subscriptions/index', [
                'subscriptions' => $subscriptions,
                'stats'         => $stats,
            ]),
            ['title' => 'Subscriptions'],
        );
    }

    public function show(string $id): void
    {
        $this->requireLogin();

        $subscription = $this->api(
            fn (string $token): array => $this->apiClient->getSubscription($token, $id),
        );

        echo layout(
            view('subscriptions/show', [
                'subscription' => $subscription,
                'models'       => self::MODELS,
            ]),
            ['title' => 'Subscription'],
        );
    }

    // ------------------------------------------------------------------
    // Create
    // ------------------------------------------------------------------

    public function createForm(): void
    {
        $this->requireLogin();

        echo layout(
            view('subscriptions/form', [
                'mode'     => 'create',
                'data'     => [],
                'old'      => [],
                'errors'   => [],
                'apiError' => null,
                'models'   => self::MODELS,
            ]),
            ['title' => 'New subscription'],
        );
    }

    public function create(): void
    {
        $this->requireLogin();
        Session::requireCsrf();

        $old = $this->oldInput();
        [$errors, $payload] = $this->validate($old);

        // The API accepts exactly these fields on create — nothing else:
        // model, post-url, subscription-geo-support, domain, user.
        // Scope comes from the signed-in token, never from the form.
        $user = trim((string) ($old['user'] ?? ''));
        $payload['user'] = $user === '' ? '*' : $user;
        $payload['subscription-geo-support'] = 'yes'; // always forced

        if ($this->isSuperUser()) {
            // Super User picks the domain explicitly.
            $domain = trim((string) ($old['domain'] ?? ''));
            if ($domain === '') {
                $errors['domain'] = 'Domain is required for Super User accounts.';
            }
            $payload['domain'] = $domain;
        } else {
            // Everyone else is pinned to the domain on their token.
            $tokenDomain = trim((string) (Auth::sessionUser()['domain'] ?? ''));
            $payload['domain'] = $tokenDomain === '' ? '*' : $tokenDomain;
        }

        if ($errors !== []) {
            $this->renderForm('create', $old, $old, $errors, null);
            return;
        }

        try {
            $created = $this->api(
                fn (string $token): array => $this->apiClient->createSubscription($token, $payload),
            );
        } catch (ApiException $e) {
            ActivityLog::log('error', sprintf(
                'Creating subscription failed (HTTP %d): %s',
                $e->getStatus(),
                $e->apiDetail(),
            ), [
                'status'    => $e->getStatus(),
                'api_detail'=> $e->apiDetail(),
                'model'     => (string) ($payload['model'] ?? ''),
                'post-url'  => (string) ($payload['post-url'] ?? ''),
            ]);
            $this->renderForm('create', $old, $old, [], $e->getMessage());
            return;
        }

        Session::flash('success', 'Subscription created.');

        $id = isset($created['id']) ? (string) $created['id'] : '';
        ActivityLog::log('create', sprintf(
            'Created subscription%s (model: %s)',
            $id !== '' ? ' ' . $id : '',
            (string) ($payload['model'] ?? ''),
        ), [
            'id'       => $id,
            'model'    => (string) ($payload['model'] ?? ''),
            'post-url' => (string) ($payload['post-url'] ?? ''),
        ]);

        redirect($id !== '' ? subscription_url($id) : '/');
    }

    // ------------------------------------------------------------------
    // Update
    // ------------------------------------------------------------------

    public function editForm(string $id): void
    {
        $this->requireLogin();
        if (!$this->isSuperUser()) {
            $this->renderScopeForbidden();
            return;
        }

        $subscription = $this->api(
            fn (string $token): array => $this->apiClient->getSubscription($token, $id),
        );

        $this->renderForm('edit', $subscription, [], [], null, $subscription);
    }

    public function update(string $id): void
    {
        $this->requireLogin();
        // Editing is Super User only — other scopes get a friendly 403
        // (the Edit action is hidden from them everywhere too).
        if (!$this->isSuperUser()) {
            $this->renderScopeForbidden();
            return;
        }
        Session::requireCsrf();

        $current = $this->api(
            fn (string $token): array => $this->apiClient->getSubscription($token, $id),
        );

        $old = $this->oldInput();
        [$errors, $payload] = $this->validate($old);

        // Exactly the fields the official PUT schema accepts — nothing else:
        // model, post-url and geo (always forced to yes).
        $payload['subscription-geo-support'] = 'yes';

        if ($errors !== []) {
            $this->renderForm('edit', $current, $old, $errors, null, $current);
            return;
        }

        try {
            $response = $this->api(function (string $token) use ($id, $payload): array {
                return $this->apiClient->updateSubscription($token, $id, $payload);
            });
        } catch (ApiException $e) {
            ActivityLog::log('error', sprintf(
                'Updating subscription %s failed (HTTP %d): %s',
                $id,
                $e->getStatus(),
                $e->apiDetail(),
            ), [
                'id'         => $id,
                'status'     => $e->getStatus(),
                'api_detail' => $e->apiDetail(),
            ]);
            $this->renderForm('edit', $current, $old, [], $e->getMessage(), $current);
            return;
        }

        $rawResponse = json_encode($response, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        ActivityLog::log('update', 'Updated subscription ' . $id, [
            'id'          => $id,
            'model'       => (string) ($payload['model'] ?? ''),
            'post-url'    => (string) ($payload['post-url'] ?? ''),
            // The API's own reply — visible on hover in the log, so a
            // "successful" update that changed nothing can be diagnosed.
            'api_response' => is_string($rawResponse) ? substr($rawResponse, 0, 500) : '',
        ]);

        Session::flash('success', 'Subscription updated.');
        redirect(subscription_url($id));
    }

    // ------------------------------------------------------------------
    // Delete
    // ------------------------------------------------------------------

    public function delete(string $id): void
    {
        $this->requireLogin();
        Session::requireCsrf();

        // Below Super User a delete never touches the API directly: it files
        // an approval request and the subscription stays untouched.
        if (!$this->isSuperUser()) {
            try {
                $current = $this->api(
                    fn (string $token): array => $this->apiClient->getSubscription($token, $id),
                );
            } catch (ApiException | NetworkException) {
                $current = [];
            }

            $this->fileApprovalRequest('delete', $id, $current, []);

            $message = 'Your delete request has been sent for approval. A Super User will review it.';

            if (Session::isAjax()) {
                $this->jsonOut(true, $message, 200, ['approval' => true]);
            }

            Session::flash('success', $message);
            redirect('/');
        }

        try {
            $this->api(function (string $token) use ($id): void {
                $this->apiClient->deleteSubscription($token, $id);
            });
        } catch (ApiException $e) {
            ActivityLog::log('error', sprintf(
                'Deleting subscription %s failed (HTTP %d): %s',
                $id,
                $e->getStatus(),
                $e->apiDetail(),
            ), [
                'id'         => $id,
                'status'     => $e->getStatus(),
                'api_detail' => $e->apiDetail(),
            ]);
            if (Session::isAjax()) {
                $this->jsonOut(false, $e->getMessage(), 400);
            }
            throw $e;
        } catch (NetworkException $e) {
            ActivityLog::log('error', 'Deleting subscription ' . $id . ' failed: ' . $e->getMessage(), ['id' => $id]);
            if (Session::isAjax()) {
                $this->jsonOut(false, $e->getMessage(), 503);
            }
            throw $e;
        }

        ActivityLog::log('delete', 'Deleted subscription ' . $id, ['id' => $id]);

        // AJAX (in-table delete): JSON so the row can be removed without a reload.
        if (Session::isAjax()) {
            $this->jsonOut(true, 'Subscription deleted.');
        }

        Session::flash('success', 'Subscription deleted.');
        redirect('/');
    }

    /** Emit a JSON response and stop (used by AJAX table actions). */
    /** @param array<string, mixed> $extra */
    private function jsonOut(bool $ok, string $message, int $status = 200, array $extra = []): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message] + $extra);
        exit;
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function requireLogin(): void
    {
        if (!$this->auth->isLoggedIn()) {
            redirect('/login');
        }
    }

    /**
     * Run an API call with the session's access token, refreshing once and
     * retrying if the API reports 401 (e.g. the token was revoked early).
     */
    private function api(callable $fn): mixed
    {
        try {
            return $fn($this->auth->accessToken());
        } catch (ApiException $e) {
            if ($e->getStatus() !== 401 || !$this->auth->isLoggedIn()) {
                throw $e;
            }

            $this->auth->refreshNow();

            return $fn($this->auth->accessToken());
        }
    }

    /** @return array<string, string> */
    private function oldInput(): array
    {
        $old = $_POST;
        unset($old['csrf']);

        return $old;
    }

    /**
     * Validate the fields shared by create and update (model + post URL).
     * Scope filters, geo support and expiry are derived server-side.
     *
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, string>, 1: array<string, mixed>} [errors, payload]
     */
    private function validate(array $input): array
    {
        $errors = [];
        $payload = [];

        $model = trim((string) ($input['model'] ?? ''));
        if (!in_array($model, self::MODELS, true)) {
            $errors['model'] = 'Choose an event model.';
        } else {
            $payload['model'] = $model;
        }

        $url = trim((string) ($input['post-url'] ?? ''));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($url === '') {
            $errors['post-url'] = 'A post URL is required.';
        } elseif (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
            $errors['post-url'] = 'Enter a valid http(s) URL, e.g. https://example.com/webhook';
        } else {
            $payload['post-url'] = $url;
        }

        return [$errors, $payload];
    }

    /** Scope granted by the signed-in token (e.g. "Super User"). */
    private function tokenScope(): string
    {
        $scope = trim((string) (Auth::sessionUser()['scope'] ?? ''));

        return $scope === '' ? 'Basic User' : $scope;
    }

    private function isSuperUser(): bool
    {
        return $this->tokenScope() === self::SUPER_USER_SCOPE;
    }

    /** Friendly 403 for actions that are Super User only (e.g. editing). */
    private function renderScopeForbidden(): void
    {
        http_response_code(403);
        echo layout(
            view('error', [
                'title'   => 'Not available',
                'message' => 'Editing subscriptions is only available to Super User accounts.',
            ]),
            ['title' => 'Edit'],
        );
    }

    /**
     * Record a delete approval request for a Super User to action.
     *
     * @param  array<string, mixed> $current Subscription snapshot (for display)
     * @return array<string, mixed> The stored request
     */
    private function fileApprovalRequest(string $type, string $id, array $current, array $requested): array
    {
        $user = Auth::sessionUser();
        $requester = trim((string) ($user['username'] ?? $user['login'] ?? ''));
        $requesterDomain = trim((string) ($user['domain'] ?? ''));

        $request = ApprovalStore::add([
            'type'             => $type,
            'subscription_id'  => $id,
            'model'            => (string) ($current['model'] ?? ''),
            'post-url'         => (string) ($current['post-url'] ?? ''),
            'domain'           => (string) ($current['domain'] ?? ''),
            'user'             => (string) ($current['user'] ?? ''),
            'requested'        => $requested,
            'requester'        => $requester,
            'requester_domain' => $requesterDomain,
        ]);

        ActivityLog::log('request', sprintf(
            '%s requested for subscription %s by %s',
            $type === 'update' ? 'Edit' : 'Delete',
            $id,
            $requester !== '' ? $requester : 'unknown',
        ), [
            'request_id' => (string) ($request['id'] ?? ''),
            'type'       => $type,
            'requester'  => $requester,
            'domain'     => $requesterDomain,
        ], $requester);

        return $request;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $old
     * @param array<string, string> $errors
     * @param array<string, mixed>|null $current Present in edit mode (read-only info)
     */
    private function renderForm(
        string $mode,
        array $data,
        array $old,
        array $errors,
        ?string $apiError,
        ?array $current = null,
    ): void {
        echo layout(
            view('subscriptions/form', [
                'mode'     => $mode,
                'data'     => $data,
                'old'      => $old,
                'errors'   => $errors,
                'apiError' => $apiError,
                'models'   => self::MODELS,
                'current'  => $current,
            ]),
            ['title' => $mode === 'edit' ? 'Edit subscription' : 'New subscription'],
        );
    }
}
