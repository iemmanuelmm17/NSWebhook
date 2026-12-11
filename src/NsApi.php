<?php

declare(strict_types=1);

/**
 * NetSapiens API v2 client: OAuth2 token endpoint plus the
 * event-subscription CRUD endpoints.
 *
 * @see https://docs.ns-api.com/v44.4/reference/post_tokens
 * @see https://docs.ns-api.com/v44.4/reference/readsubscriptions
 */
final class NsApi
{
    public function __construct(
        private readonly Config $config,
        private readonly HttpClient $http,
    ) {
    }

    // ------------------------------------------------------------------
    // Authentication (OAuth 2.0 password / refresh_token grants)
    // ------------------------------------------------------------------

    /**
     * Exchange a username + password for an access token.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int, user: array<string, string>}
     */
    public function login(string $username, string $password): array
    {
        return $this->requestToken([
            'grant_type'    => 'password',
            'client_id'     => $this->config->str('client_id'),
            'client_secret' => $this->config->str('client_secret'),
            'username'      => $username,
            'password'      => $password,
        ]);
    }

    /**
     * Exchange a refresh token for a new access token.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int, user: array<string, string>}
     */
    public function refresh(string $refreshToken): array
    {
        return $this->requestToken([
            'grant_type'     => 'refresh_token',
            'client_id'      => $this->config->str('client_id'),
            'client_secret'  => $this->config->str('client_secret'),
            'refresh_token'  => $refreshToken,
        ]);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int, user: array<string, string>}
     */
    private function requestToken(array $body): array
    {
        $resp = $this->http->request('POST', $this->base() . '/ns-api/v2/tokens', $body);
        $data = $this->asArray($resp['json']);

        if ($resp['status'] < 200 || $resp['status'] >= 300) {
            $apiMessage = $this->apiMessage($data);
            if ($apiMessage === null) {
                $apiMessage = ($body['grant_type'] ?? '') === 'refresh_token'
                    ? 'Your session has expired. Please sign in again.'
                    : 'Sign-in failed. Please check your username and password.';
            }
            error_log(sprintf(
                '[NSWebhook] Token request failed (HTTP %d): %s',
                $resp['status'],
                substr($resp['body'], 0, 500),
            ));

            throw new ApiException($apiMessage, $resp['status'], $data, null, $resp['body']);
        }

        if (empty($data['access_token']) || !is_string($data['access_token'])) {
            throw new ApiException('The API returned an unexpected token response.', $resp['status'], $data);
        }

        $expiresIn = (int) ($data['expires_in'] ?? 3600);

        return [
            'access_token'  => $data['access_token'],
            'refresh_token' => is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : '',
            // Refresh 30s before the API-side expiry to avoid racing it.
            'expires_at'    => time() + max(60, $expiresIn - 30),
            'user'          => [
                'username'     => (string) ($data['username'] ?? ''),
                'login'        => (string) ($data['login'] ?? ''),
                'display_name' => (string) ($data['displayName'] ?? ''),
                'email'        => (string) ($data['user_email'] ?? ''),
                'scope'        => (string) ($data['scope'] ?? ''),
                'domain'       => (string) ($data['domain'] ?? ''),
                'territory'    => (string) ($data['territory'] ?? ''),
                'uid'          => (string) ($data['uid'] ?? ''),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Event subscriptions
    // ------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function listSubscriptions(string $token): array
    {
        $resp = $this->http->request('GET', $this->subscriptionsUrl(), null, $this->auth($token));
        $this->assertOk($resp, 'Unable to load subscriptions.');

        if ($resp['body'] !== '' && $resp['json'] === null) {
            throw new ApiException('The API returned an invalid (non-JSON) response.', $resp['status']);
        }

        $data = $resp['json'];
        if (is_array($data) && isset($data['subscriptions']) && is_array($data['subscriptions'])) {
            $data = $data['subscriptions'];
        }
        if (!is_array($data)) {
            throw new ApiException('Unexpected response while listing subscriptions.', $resp['status']);
        }

        $list = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                $list[] = $row;
            }
        }

        return $list;
    }

    /** @return array<string, mixed> */
    public function getSubscription(string $token, string $id): array
    {
        $resp = $this->http->request(
            'GET',
            $this->subscriptionsUrl($id),
            null,
            $this->auth($token),
        );
        $this->assertOk($resp, 'Unable to load the subscription.');

        $data = $this->asArray($resp['json']);
        if ($data === []) {
            throw new ApiException('The API returned an empty subscription record.', $resp['status']);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed> The created record (includes the new id)
     */
    public function createSubscription(string $token, array $payload): array
    {
        $resp = $this->http->request(
            'POST',
            $this->subscriptionsUrl(),
            $payload,
            $this->auth($token),
        );
        $this->assertOk($resp, 'Unable to create the subscription.');

        return $this->asArray($resp['json']);
    }

    /**
     * @param  array<string, mixed> $payload
     * @param  string|null          $domainScope Domain path segment (see subscriptionsUrl)
     * @return array<string, mixed> The API's response body (for logging)
     */
    public function updateSubscription(string $token, string $id, array $payload, ?string $domainScope = null): array
    {
        $resp = $this->http->request(
            'PUT',
            $this->subscriptionsUrl($id, $domainScope),
            $payload,
            $this->auth($token),
        );
        $this->assertOk($resp, 'Unable to update the subscription.');

        return $this->asArray($resp['json']);
    }

    /** @param string|null $domainScope Domain path segment (see subscriptionsUrl) */
    public function deleteSubscription(string $token, string $id, ?string $domainScope = null): void
    {
        $resp = $this->http->request(
            'DELETE',
            $this->subscriptionsUrl($id, $domainScope),
            null,
            $this->auth($token),
        );
        $this->assertOk($resp, 'Unable to delete the subscription.');
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function base(): string
    {
        return rtrim($this->config->str('api_base_url', 'https://ns-api.com'), '/');
    }

    /**
     * @param string|null $domainScope Domain path segment for the domain-scoped
     *                                 route (/domains/{domain}/subscriptions/{id});
     *                                 null → the plain route. Below Super User
     *                                 the plain route answers 401 Invalid Scope.
     */
    private function subscriptionsUrl(string $id = '', ?string $domainScope = null): string
    {
        $id = trim($id);
        $base = $this->base() . '/ns-api/v2/subscriptions';

        if ($domainScope !== null && $id !== '') {
            return $this->base() . '/ns-api/v2/domains/' . rawurlencode(trim($domainScope))
                . '/subscriptions/' . rawurlencode($id);
        }

        if ($id !== '') {
            $base .= '/' . rawurlencode($id);
        }

        return $base;
    }

    /** @return list<string> */
    private function auth(string $token): array
    {
        return ['Authorization: Bearer ' . $token];
    }

    /** @param array{status: int, body: string, json: mixed} $resp */
    private function assertOk(array $resp, string $fallback): void
    {
        if ($resp['status'] >= 200 && $resp['status'] < 300) {
            // Some endpoints report a failure inside a 2xx body:
            // {"code": 400, "message": "…"} — treat it as an error so a
            // rejected update can never show a success message.
            $data = $this->asArray($resp['json']);
            $code = $data['code'] ?? null;
            if ((is_int($code) || (is_string($code) && ctype_digit($code)))
                && (int) $code >= 400
            ) {
                throw new ApiException(
                    $this->message($data, $resp, $fallback),
                    (int) $code,
                    $data,
                    null,
                    $resp['body'],
                );
            }

            return;
        }

        $data = $this->asArray($resp['json']);

        throw new ApiException(
            $this->message($data, $resp, $fallback),
            $resp['status'],
            $data,
            null,
            $resp['body'],
        );
    }

    /**
     * Build a user-facing error message. Never exposes raw HTTP status
     * codes — the API's own message is preferred, otherwise a friendly
     * explanation of what went wrong. Details go to the server log.
     *
     * @param array{status: int, body: string, json: mixed} $resp
     */
    private function message(array $data, array $resp, string $fallback): string
    {
        $apiMessage = $this->apiMessage($data);
        if ($apiMessage !== null) {
            return $apiMessage;
        }

        error_log(sprintf(
            '[NSWebhook] API error (HTTP %d): %s',
            $resp['status'],
            substr($resp['body'], 0, 500),
        ));

        return match (true) {
            $resp['status'] >= 500 => 'The API server is having trouble right now. Please try again in a moment.',
            $resp['status'] === 400, $resp['status'] === 422 =>
                'The API could not accept some of the submitted information. Please review the form and try again.',
            $resp['status'] === 401 => 'You are not authorized for this request. Please sign in again.',
            $resp['status'] === 403 => 'Your account does not have permission to perform this action.',
            $resp['status'] === 404 => 'That record could not be found — it may have been deleted.',
            $resp['status'] === 409 => 'That request conflicts with an existing record.',
            $resp['status'] === 429 => 'Too many requests — please wait a moment and try again.',
            default => $fallback,
        };
    }

    /** A specific, human-readable message the API returned (if any). */
    private function apiMessage(array $data): ?string
    {
        foreach (['message', 'error_description', 'error', 'detail'] as $key) {
            if (isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '') {
                return trim($data[$key]);
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function asArray(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
