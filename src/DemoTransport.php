<?php

declare(strict_types=1);

/**
 * Demo-mode transport: canned NetSapiens API responses with sample data
 * persisted to a temp file, so the portal can be explored without live
 * OAuth credentials. Enabled only by setting 'demo_mode' => true in the
 * configuration (see config/config.php) — never enable it in production.
 */
final class DemoTransport
{
    /** @return callable(string, string, ?string, array): array{status: int, body: string, json: mixed} */
    public static function handler(): callable
    {
        return static function (string $method, string $url, ?string $body, array $headers): array {
            $json = static fn (array $data, int $status = 200): array => [
                'status' => $status,
                'body'   => (string) json_encode($data),
                'json'   => $data,
            ];

            // --- OAuth token endpoint (accepts any credentials) -------------
            if (str_ends_with($url, '/ns-api/v2/tokens')) {
                $grant = json_decode((string) $body, true) ?: [];
                $refresh = ($grant['grant_type'] ?? '') === 'refresh_token';

                return $json([
                    'access_token'  => $refresh ? 'demo-refreshed' : 'demo-access',
                    'refresh_token' => 'demo-refresh',
                    'expires_in'    => 3600,
                    'token_type'    => 'Bearer',
                    'username'      => (string) ($grant['username'] ?? 'demo@demo.local'),
                    'displayName'   => 'Demo User',
                    'scope'         => 'Super User',
                    'domain'        => '*',
                    'territory'     => '*',
                    'uid'           => 'demo@demo.local',
                    'login'         => 'demo@demo.local',
                    'user_email'    => 'demo@demo.local',
                    'client_id'     => 'demo',
                    'apiversion'    => 'demo',
                ]);
            }

            // --- Subscriptions ------------------------------------------------
            if (preg_match('#/ns-api/v2/subscriptions$#', $url) === 1) {
                if ($method === 'POST') {
                    $sent = json_decode((string) $body, true) ?: [];
                    $row = array_merge([
                        'id'                             => bin2hex(random_bytes(16)),
                        'status'                         => 'pending',
                        'error-count'                    => 0,
                        'posts-count'                    => 0,
                        'subscription-creation-datetime' => date('Y-m-d H:i:s'),
                        'subscription-expires-datetime'  => date('Y-m-d H:i:s', strtotime('+20 years')),
                        'current-active-server'          => '',
                        'reseller'                       => '*',
                        'domain'                         => '*',
                        'user'                           => '*',
                        'subscription-geo-support'       => 'yes',
                    ], $sent);

                    $rows = self::rows();
                    $rows[] = $row;
                    self::save($rows);

                    return $json($row);
                }

                return $json(self::rows());
            }

            if (preg_match('#/ns-api/v2/subscriptions/([^/]+)$#', $url, $m) !== 1) {
                return $json(['code' => 404, 'message' => 'Demo: no such endpoint (' . $method . ' ' . $url . ')'], 404);
            }

            $id = rawurldecode($m[1]);
            $rows = self::rows();
            $index = null;
            foreach ($rows as $i => $row) {
                if (($row['id'] ?? '') === $id) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                return $json(['code' => 404, 'message' => 'Demo: subscription not found'], 404);
            }

            if ($method === 'GET') {
                return $json($rows[$index]);
            }

            if ($method === 'PUT') {
                $sent = json_decode((string) $body, true) ?: [];
                foreach ($sent as $key => $value) {
                    if ($key === 'id') {
                        continue;
                    }
                    $rows[$index][$key] = $value;
                }
                self::save($rows);

                return $json(['code' => 202, 'message' => 'Subscription updated (demo)'], 202);
            }

            if ($method === 'DELETE') {
                unset($rows[$index]);
                self::save(array_values($rows));

                return $json(['code' => 202, 'message' => 'Subscription deleted (demo)'], 202);
            }

            return $json(['code' => 405, 'message' => 'Method not allowed'], 405);
        };
    }

    /** @return list<array<string, mixed>> */
    private static function rows(): array
    {
        $file = self::file();
        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $seed = self::seed();
        self::save($seed);

        return $seed;
    }

    /** @param list<array<string, mixed>> $rows */
    private static function save(array $rows): void
    {
        @file_put_contents(self::file(), (string) json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private static function file(): string
    {
        return rtrim(sys_get_temp_dir(), '/') . '/nswebhook_demo_subscriptions.json';
    }

    /** @return list<array<string, mixed>> */
    private static function seed(): array
    {
        return [
            [
                'id'                             => 'demo0000000000000000000000000001',
                'model'                          => 'call',
                'post-url'                       => 'https://webhook.example.com/events/call',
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
                'error-count'                    => 0,
                'posts-count'                    => 1284,
            ],
            [
                'id'                             => 'demo0000000000000000000000000002',
                'model'                          => 'cdr',
                'post-url'                       => 'https://webhook.example.com/events/cdr',
                'subscription-geo-support'       => 'no',
                'user-scope'                     => 'Office Manager',
                'reseller'                       => '*',
                'domain'                         => 'acme.example.com',
                'user'                           => '*',
                'subscription-creation-datetime' => '2026-12-01 08:00:00',
                'subscription-expires-datetime'  => '2027-12-01 08:00:00',
                'preferred-server'               => '',
                'current-active-server'          => 'core2.example.com',
                'status'                         => 'error',
                'error-count'                    => 7,
                'posts-count'                    => 315,
            ],
            [
                'id'                             => 'demo0000000000000000000000000003',
                'model'                          => 'message',
                'post-url'                       => 'https://webhook.example.com/events/message',
                'subscription-geo-support'       => 'yes',
                'user-scope'                     => 'Basic User',
                'reseller'                       => '*',
                'domain'                         => '*',
                'user'                           => 'agent1@acme.example.com',
                'subscription-creation-datetime' => '2026-12-09 14:45:00',
                'subscription-expires-datetime'  => '',
                'preferred-server'               => '',
                'current-active-server'          => '',
                'status'                         => 'pending',
                'error-count'                    => 0,
                'posts-count'                    => 0,
            ],
        ];
    }
}
