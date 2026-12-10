<?php

declare(strict_types=1);

/**
 * Minimal JSON HTTP client. Uses ext-curl when available and falls back
 * to stream contexts so the portal runs on a stock PHP install.
 */
final class HttpClient
{
    /**
     * Test seam: when set, requests are routed through this callable
     * instead of the network. Used by the bundled test suite only.
     *
     * @var (callable(string $method, string $url, ?string $body, array $headers): array{status: int, body: string, json: mixed})|null
     */
    public static $testTransport = null;

    /**
     * @param array<string, mixed>|null $payload JSON body (null = no body)
     * @param list<string>              $headers Extra raw headers
     *
     * @return array{status: int, body: string, json: mixed}
     */
    public function request(string $method, string $url, ?array $payload = null, array $headers = []): array
    {
        $body = null;
        if ($payload !== null) {
            $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                throw new RuntimeException('Unable to encode request payload: ' . json_last_error_msg());
            }
            $body = $encoded;
        }

        $headers = array_merge(['Accept: application/json'], $headers);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        if (self::$testTransport !== null) {
            return (self::$testTransport)($method, $url, $body, $headers);
        }

        return function_exists('curl_init')
            ? $this->viaCurl($method, $url, $body, $headers)
            : $this->viaStream($method, $url, $body, $headers);
    }

    /** @param list<string> $headers */
    private function viaCurl(string $method, string $url, ?string $body, array $headers): array
    {
        $ch = curl_init();
        if ($ch === false) {
            throw new RuntimeException('Unable to initialise HTTP client.');
        }

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            error_log('[NSWebhook] API network error (curl): ' . $error);
            throw new NetworkException(
                'We could not reach the API server. Please check the connection and try again.',
            );
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return $this->pack($status, (string) $response);
    }

    /** @param list<string> $headers */
    private function viaStream(string $method, string $url, ?string $body, array $headers): array
    {
        $options = [
            'http' => [
                'method'          => $method,
                'header'          => implode("\r\n", $headers),
                'timeout'         => 30,
                'ignore_errors'   => true,
            ],
        ];
        if ($body !== null) {
            $options['http']['content'] = $body;
        }

        $context = stream_context_create($options);
        $response = @file_get_contents($url, false, $context);

        $status = 0;
        $firstHeader = ($http_response_header ?? [])[0] ?? null;
        if (is_string($firstHeader) && preg_match('#HTTP/\S+\s+(\d{3})#', $firstHeader, $matches)) {
            $status = (int) $matches[1];
        }

        if ($response === false && $status === 0) {
            error_log('[NSWebhook] API network error (streams) for ' . $url);
            throw new NetworkException(
                'We could not reach the API server. Please check the connection and try again.',
            );
        }

        return $this->pack($status, (string) $response);
    }

    /** @return array{status: int, body: string, json: mixed} */
    private function pack(int $status, string $body): array
    {
        $decoded = $body === '' ? null : json_decode($body, true);

        return [
            'status' => $status,
            'body'   => $body,
            'json'   => $decoded,
        ];
    }
}
