<?php

declare(strict_types=1);

/** Error raised when the NetSapiens API rejects a request. */
final class ApiException extends RuntimeException
{
    /** @param array<string, mixed> $payload Decoded error body (may be empty) */
    public function __construct(
        string $message,
        private readonly int $status = 0,
        private readonly array $payload = [],
        ?Throwable $previous = null,
        private readonly string $rawBody = '',
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getRawBody(): string
    {
        return $this->rawBody;
    }

    /**
     * The API's actual error detail for logs: the message the API returned,
     * otherwise the raw response body. Never shown in the portal UI —
     * users get the friendly getMessage() instead.
     */
    public function apiDetail(): string
    {
        foreach (['message', 'error_description', 'error', 'detail'] as $key) {
            $value = $this->payload[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $raw = trim((string) preg_replace('/\s+/', ' ', $this->rawBody));
        if ($raw !== '') {
            return function_exists('mb_substr')
                ? mb_substr($raw, 0, 300)
                : substr($raw, 0, 300);
        }

        return 'The API returned no error details.';
    }
}
