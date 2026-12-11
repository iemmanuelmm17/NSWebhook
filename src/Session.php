<?php

declare(strict_types=1);

/** Session-scoped helpers: CSRF tokens and flash messages. */
final class Session
{
    private const CSRF_KEY = '_csrf';
    private const FLASH_KEY = '_flash';

    public static function csrf(): string
    {
        if (empty($_SESSION[self::CSRF_KEY]) || !is_string($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::CSRF_KEY];
    }

    public static function checkCsrf(mixed $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::csrf(), $token);
    }

    /** True when the request was made by our JS (fetch/XHR). */
    public static function isAjax(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    /** Abort the current POST/DELETE request when the CSRF token is missing/invalid. */
    public static function requireCsrf(): void
    {
        if (self::checkCsrf($_POST['csrf'] ?? null)) {
            return;
        }

        ActivityLog::log('error', sprintf(
            'CSRF validation failed for %s %s',
            (string) ($_SERVER['REQUEST_METHOD'] ?? '?'),
            (string) ($_SERVER['REQUEST_URI'] ?? '?'),
        ));

        if (self::isAjax()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'      => false,
                'message' => 'Your form session has expired. Please try again.',
            ]);
            exit;
        }

        self::flash('error', 'Your form session has expired. Please try again.');

        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '/');
        $path = parse_url($referer, PHP_URL_PATH);
        redirect(is_string($path) && str_starts_with($path, '/') ? $path : '/');
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION[self::FLASH_KEY][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type: string, message: string}> */
    public static function pullFlashes(): array
    {
        $flashes = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        return is_array($flashes) ? array_values($flashes) : [];
    }
}
