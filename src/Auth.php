<?php

declare(strict_types=1);

/**
 * Portal session state around the OAuth tokens returned by the API.
 * Tokens live in the PHP session and are transparently refreshed.
 */
final class Auth
{
    private const KEY = '_ns_auth';

    public function __construct(
        private readonly NsApi $api,
        private readonly Config $config,
    ) {
    }

    /** Whether the PHP session currently holds tokens. */
    public static function signedIn(): bool
    {
        return isset($_SESSION[self::KEY]) && is_array($_SESSION[self::KEY]);
    }

    /** @return array<string, string> */
    public static function sessionUser(): array
    {
        $user = $_SESSION[self::KEY]['user'] ?? null;

        return is_array($user) ? $user : [];
    }

    public function isLoggedIn(): bool
    {
        return self::signedIn();
    }

    /** Perform the OAuth password grant and store the result in the session. */
    public function attempt(string $username, string $password): void
    {
        $this->store($this->api->login($username, $password));
    }

    /** @return array<string, string> */
    public function user(): array
    {
        return self::sessionUser();
    }

    /**
     * Return a valid access token, refreshing it first when close to expiry.
     */
    public function accessToken(): string
    {
        if (!self::signedIn()) {
            throw new ApiException('Your session has expired. Please sign in again.', 401);
        }

        $expiresAt = (int) ($_SESSION[self::KEY]['expires_at'] ?? 0);
        if (time() >= $expiresAt) {
            $this->refreshNow();
        }

        return (string) ($_SESSION[self::KEY]['access_token'] ?? '');
    }

    /** Force a refresh-token exchange right now (e.g. after an API 401). */
    public function refreshNow(): void
    {
        $refreshToken = (string) ($_SESSION[self::KEY]['refresh_token'] ?? '');
        if (!self::signedIn() || $refreshToken === '') {
            $this->logout();
            throw new ApiException('Your session has expired. Please sign in again.', 401);
        }

        try {
            $token = $this->api->refresh($refreshToken);
        } catch (ApiException $e) {
            $this->logout();
            // Keep the underlying API detail so the activity log can show it.
            throw new ApiException(
                'Your session has expired. Please sign in again.',
                401,
                $e->getPayload(),
                $e,
                $e->getRawBody(),
            );
        }

        $this->store($token);
    }

    public function logout(): void
    {
        unset($_SESSION[self::KEY]);
    }

    /** @param array{access_token: string, refresh_token: string, expires_at: int, user: array<string, string>} $token */
    private function store(array $token): void
    {
        $_SESSION[self::KEY] = $token;
    }
}
