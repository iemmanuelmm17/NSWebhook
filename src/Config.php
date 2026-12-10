<?php

declare(strict_types=1);

final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    /** @return array<string, mixed> */
    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException("Configuration file not found: {$path}");
        }

        $values = require $path;
        if (!is_array($values)) {
            throw new RuntimeException('Configuration file must return an array.');
        }

        return new self($values);
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    /** True once real OAuth credentials have been placed in the config. */
    public function isConfigured(): bool
    {
        $id = $this->str('client_id');
        $secret = $this->str('client_secret');

        return $id !== ''
            && $secret !== ''
            && !str_contains($id, 'REPLACE')
            && !str_contains($secret, 'REPLACE');
    }
}
