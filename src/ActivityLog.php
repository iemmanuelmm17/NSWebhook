<?php

declare(strict_types=1);

/**
 * File-backed activity log (storage/logs/activity.jsonl).
 *
 * Records sign-ins (success and failure), subscription create/update/delete,
 * and errors. The portal shows it to Super User accounts only
 * (see LogsController). One JSON object per line, oldest first.
 */
final class ActivityLog
{
    private const RELATIVE_FILE = '/storage/logs/activity.jsonl';
    private const ROTATE_BYTES = 2_000_000;

    /**
     * Append one entry. Never throws — logging must not break requests.
     *
     * @param array<string, mixed> $context
     */
    public static function log(string $type, string $message, array $context = [], ?string $user = null): void
    {
        $dir = APP_ROOT . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $file = APP_ROOT . self::RELATIVE_FILE;
        $size = is_file($file) ? @filesize($file) : false;
        if ($size !== false && $size > self::ROTATE_BYTES) {
            @rename($file, $file . '.1');
        }

        $entry = [
            'ts'      => gmdate('Y-m-d H:i:s'),
            'type'    => $type,
            'user'    => $user ?? self::currentUser(),
            'ip'      => self::ip(),
            'message' => $message,
        ];
        if ($context !== []) {
            $entry['context'] = $context;
        }

        @file_put_contents(
            $file,
            json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            FILE_APPEND | LOCK_EX,
        );
    }

    /**
     * Newest-first slice of the log.
     *
     * @return list<array<string, mixed>>
     */
    public static function read(int $limit = 500): array
    {
        $file = APP_ROOT . self::RELATIVE_FILE;
        if (!is_file($file)) {
            return [];
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }

        $entries = [];
        foreach (array_reverse($lines) as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
            if (count($entries) >= $limit) {
                break;
            }
        }

        return $entries;
    }

    private static function currentUser(): string
    {
        if (!Auth::signedIn()) {
            return '-';
        }

        $user = Auth::sessionUser();
        foreach (['username', 'login', 'display_name'] as $key) {
            $value = $user[$key] ?? '';
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '-';
    }

    private static function ip(): string
    {
        $forwarded = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if ($first !== '') {
                return $first;
            }
        }

        return (string) ($_SERVER['REMOTE_ADDR'] ?? '-');
    }
}
