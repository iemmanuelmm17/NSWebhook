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

    /** User scopes accepted by the API. */
    private const SCOPES = [
        'Basic User',
        'Simple User',
        'Advanced User',
        'Call Center Agent',
        'Site Manager',
        'Call Center Supervisor',
        'Office Manager',
        'Reseller',
        'Super User',
        'NDP',
        'No Portal',
    ];

    /** Fields the PUT endpoint documents as editable. */
    private const UPDATE_FIELDS = [
        'model',
        'post-url',
        'subscription-geo-support',
        'subscription-expires-datetime',
        'preferred-server',
    ];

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
                'models'        => self::MODELS,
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
                'scopes'       => self::SCOPES,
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
                'scopes'   => self::SCOPES,
            ]),
            ['title' => 'New subscription'],
        );
    }

    public function create(): void
    {
        $this->requireLogin();
        Session::requireCsrf();

        $old = $this->oldInput();
        [$errors, $payload] = $this->validate($old, false);

        if ($errors !== []) {
            $this->renderForm('create', $old, $old, $errors, null);
            return;
        }

        try {
            $created = $this->api(
                fn (string $token): array => $this->apiClient->createSubscription($token, $payload),
            );
        } catch (ApiException $e) {
            $this->renderForm('create', $old, $old, [], $e->getMessage());
            return;
        }

        Session::flash('success', 'Subscription created.');

        $id = isset($created['id']) ? (string) $created['id'] : '';
        redirect($id !== '' ? subscription_url($id) : '/');
    }

    // ------------------------------------------------------------------
    // Update
    // ------------------------------------------------------------------

    public function editForm(string $id): void
    {
        $this->requireLogin();

        $subscription = $this->api(
            fn (string $token): array => $this->apiClient->getSubscription($token, $id),
        );

        $this->renderForm('edit', $subscription, [], [], null, $subscription);
    }

    public function update(string $id): void
    {
        $this->requireLogin();
        Session::requireCsrf();

        $current = $this->api(
            fn (string $token): array => $this->apiClient->getSubscription($token, $id),
        );

        $old = $this->oldInput();
        [$errors, $payload] = $this->validate($old, true);

        // Only the fields documented for PUT, plus optional counter resets.
        $payload = array_intersect_key($payload, array_flip(self::UPDATE_FIELDS));
        if (!empty($old['reset_errors'])) {
            $payload['error-count'] = 0;
        }
        if (!empty($old['reset_posts'])) {
            $payload['posts-count'] = 0;
        }

        if ($errors !== []) {
            $this->renderForm('edit', $current, $old, $errors, null, $current);
            return;
        }

        try {
            $this->api(function (string $token) use ($id, $payload): void {
                $this->apiClient->updateSubscription($token, $id, $payload);
            });
        } catch (ApiException $e) {
            $this->renderForm('edit', $current, $old, [], $e->getMessage(), $current);
            return;
        }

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

        $this->api(function (string $token) use ($id): void {
            $this->apiClient->deleteSubscription($token, $id);
        });

        Session::flash('success', 'Subscription deleted.');
        redirect('/');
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
     * Validate submitted fields into an API payload.
     *
     * @param array<string, mixed> $input
     *
     * @return array{0: array<string, string>, 1: array<string, mixed>} [errors, payload]
     */
    private function validate(array $input, bool $isUpdate): array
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

        $geo = (string) ($input['subscription-geo-support'] ?? 'yes');
        $payload['subscription-geo-support'] = in_array($geo, ['yes', 'no'], true) ? $geo : 'yes';

        $expires = trim((string) ($input['subscription-expires-datetime'] ?? ''));
        if ($expires !== '') {
            $normalized = $this->normalizeDatetime($expires);
            if ($normalized === null) {
                $errors['subscription-expires-datetime'] = 'Enter a valid date and time.';
            } else {
                $payload['subscription-expires-datetime'] = $normalized;
            }
        }

        $server = trim((string) ($input['preferred-server'] ?? ''));
        if ($server !== '') {
            $payload['preferred-server'] = $server;
        }

        if ($isUpdate) {
            // Scope filters are set at creation time and not editable via PUT.
            return [$errors, $payload];
        }

        $scope = (string) ($input['user-scope'] ?? '');
        if (!in_array($scope, self::SCOPES, true)) {
            $errors['user-scope'] = 'Choose a user scope.';
        } else {
            $payload['user-scope'] = $scope;
        }

        foreach (['reseller', 'domain', 'user'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            $payload[$field] = $value === '' ? '*' : $value;
        }

        return [$errors, $payload];
    }

    /** Convert "YYYY-MM-DDTHH:MM[:SS]" to the API's "YYYY-MM-DD HH:MM:SS". */
    private function normalizeDatetime(string $value): ?string
    {
        $value = str_replace('T', ' ', trim($value));
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            $value .= ':00';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            return null;
        }

        $date = DateTime::createFromFormat('Y-m-d H:i:s', $value);
        if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
            return null;
        }

        return $value;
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
                'scopes'   => self::SCOPES,
                'current'  => $current,
            ]),
            ['title' => $mode === 'edit' ? 'Edit subscription' : 'New subscription'],
        );
    }
}
