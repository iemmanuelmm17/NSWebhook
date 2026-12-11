<?php

declare(strict_types=1);

// Serve static assets directly when running under PHP's built-in server.
if (PHP_SAPI === 'cli-server') {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($requestPath) && $requestPath !== '/' && is_file(__DIR__ . $requestPath)) {
        return false;
    }
}

$config = require dirname(__DIR__) . '/src/bootstrap.php';

$http = new HttpClient();
// Demo mode: mock the NetSapiens API with locally persisted sample data.
// Never enable this against a real deployment (the test suite pre-installs
// its own transport, which takes precedence).
if (HttpClient::$testTransport === null && $config->get('demo_mode', false) === true) {
    HttpClient::$testTransport = DemoTransport::handler();
}

$api = new NsApi($config, $http);
$auth = new Auth($api, $config);

$router = new Router();

$authController = new AuthController($auth, $config);
$router->add('GET', '/login', static fn () => $authController->showLogin());
$router->add('POST', '/login', static fn () => $authController->login());
$router->add('POST', '/logout', static fn () => $authController->logout());

$subscriptions = new SubscriptionController($auth, $api, $config);

$docs = new DocsController();
$logs = new LogsController();
$approvals = new ApprovalsController($auth, $api, $config);

$router->add('GET', '/approvals', static fn () => $approvals->index());
$router->add('POST', '/approvals/{id}/approve', static fn (array $p) => $approvals->approve($p['id']));
$router->add('POST', '/approvals/{id}/reject', static fn (array $p) => $approvals->reject($p['id']));

$router->add('GET', '/', static fn () => $subscriptions->index());
$router->add('GET', '/subscriptions', static fn () => $subscriptions->index());
$router->add('GET', '/docs', static fn () => $docs->index());
$router->add('GET', '/logs', static fn () => $logs->index());

// Static segments must be registered before '/subscriptions/{id}'.
$router->add('GET', '/subscriptions/create', static fn () => $subscriptions->createForm());
$router->add('POST', '/subscriptions/create', static fn () => $subscriptions->create());

$router->add('GET', '/subscriptions/{id}/edit', static fn (array $p) => $subscriptions->editForm($p['id']));
$router->add('POST', '/subscriptions/{id}/edit', static fn (array $p) => $subscriptions->update($p['id']));
$router->add('POST', '/subscriptions/{id}/delete', static fn (array $p) => $subscriptions->delete($p['id']));
$router->add('GET', '/subscriptions/{id}', static fn (array $p) => $subscriptions->show($p['id']));

try {
    $router->dispatch(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_SERVER['REQUEST_URI'] ?? '/'),
    );
} catch (ApiException $e) {
    $apiStatus = $e->getStatus();

    if ($apiStatus === 401) {
        ActivityLog::log('error', sprintf(
            'Session rejected by the API (HTTP %d): %s',
            $apiStatus,
            $e->apiDetail(),
        ), ['status' => $apiStatus, 'api_detail' => $e->apiDetail()]);
        $auth->logout();
        Session::flash('error', $e->getMessage());
        redirect('/login');
    }

    ActivityLog::log('error', sprintf(
        'API request failed (HTTP %d): %s',
        $apiStatus,
        $e->apiDetail(),
    ), ['status' => $apiStatus, 'api_detail' => $e->apiDetail()]);

    // Friendly message only — HTTP codes stay in the server log.
    $status = $e->getStatus();
    http_response_code($status >= 400 && $status < 500 ? $status : 502);
    echo layout(
        view('error', [
            'title'   => 'Something went wrong',
            'message' => $e->getMessage(),
        ]),
        ['title' => 'Error'],
    );
} catch (NetworkException $e) {
    ActivityLog::log('error', 'Could not reach the API: ' . $e->getMessage());
    http_response_code(503);
    echo layout(
        view('error', [
            'title'   => 'Cannot reach the API',
            'message' => $e->getMessage(),
        ]),
        ['title' => 'Connection problem'],
    );
} catch (Throwable $e) {
    error_log(sprintf(
        '[NSWebhook] %s in %s:%d',
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
    ));
    ActivityLog::log('error', 'Unhandled error: ' . $e->getMessage(), [
        'at' => $e->getFile() . ':' . $e->getLine(),
    ]);
    http_response_code(500);
    echo layout(
        view('error', [
            'title'   => 'Something went wrong',
            'message' => 'An unexpected error occurred. Details have been written to the server log.',
        ]),
        ['title' => 'Error'],
    );
}
