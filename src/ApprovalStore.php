<?php

declare(strict_types=1);

/**
 * File-backed store for edit/delete approval requests.
 *
 * Below Super User, edit and delete never touch the API directly — they are
 * recorded here and a Super User applies or rejects them. Stored as JSON at
 * storage/approvals.json (git-ignored). Never throws: a broken store must
 * not break a request.
 */
final class ApprovalStore
{
    /** @return list<array<string, mixed>> newest first */
    public static function all(): array
    {
        $rows = self::load();

        usort($rows, static function (array $a, array $b): int {
            return strcmp(
                (string) ($b['created_ts'] ?? ''),
                (string) ($a['created_ts'] ?? ''),
            );
        });

        return array_values($rows);
    }

    public static function pendingCount(): int
    {
        $count = 0;
        foreach (self::load() as $row) {
            if (($row['status'] ?? '') === 'pending') {
                $count++;
            }
        }

        return $count;
    }

    /** @return array<string, mixed>|null */
    public static function find(string $id): ?array
    {
        foreach (self::load() as $row) {
            if (($row['id'] ?? '') === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed> $request
     * @return array<string, mixed> The stored request (with id/status/timestamps)
     */
    public static function add(array $request): array
    {
        $rows = self::load();

        $request['id'] = self::nextId();
        $request['status'] = 'pending';
        $request['created_ts'] = gmdate('Y-m-d H:i:s');
        $request['resolved_ts'] = '';
        $request['resolved_by'] = '';

        $rows[] = $request;
        self::save($rows);

        return $request;
    }

    public static function resolve(string $id, string $status, string $by): bool
    {
        $rows = self::load();
        $found = false;

        foreach ($rows as $i => $row) {
            if (($row['id'] ?? '') === $id) {
                $rows[$i]['status'] = $status;
                $rows[$i]['resolved_ts'] = gmdate('Y-m-d H:i:s');
                $rows[$i]['resolved_by'] = $by;
                $found = true;
                break;
            }
        }

        if ($found) {
            self::save($rows);
        }

        return $found;
    }

    private static function nextId(): string
    {
        return 'apr-' . bin2hex(random_bytes(8));
    }

    /** @return list<array<string, mixed>> */
    private static function load(): array
    {
        $raw = @file_get_contents(self::file());
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    /** @param list<array<string, mixed>> $rows */
    private static function save(array $rows): void
    {
        $dir = dirname(self::file());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        @file_put_contents(
            self::file(),
            (string) json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX,
        );
    }

    private static function file(): string
    {
        return APP_ROOT . '/storage/approvals.json';
    }
}
