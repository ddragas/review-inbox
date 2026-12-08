<?php

declare(strict_types=1);

namespace App\Infrastructure\Sau;

use App\Exceptions\Sau\GatewayUnavailable;

/**
 * Typed, read-only access to a decoded JSON object. A missing or mistyped required value means
 * the platform answered with a shape we do not know, which is reported as GatewayUnavailable.
 */
final readonly class Payload
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    private function __construct(private array $data, private string $path) {}

    public static function from(mixed $data, string $path = 'response'): self
    {
        if (! is_array($data)) {
            throw new GatewayUnavailable("Unexpected answer from the review platform: {$path} is not an object.");
        }

        return new self($data, $path);
    }

    public function child(string $key): self
    {
        return self::from($this->data[$key] ?? null, "{$this->path}.{$key}");
    }

    public function childOrNull(string $key): ?self
    {
        return is_array($this->data[$key] ?? null) ? $this->child($key) : null;
    }

    /**
     * @return list<self>
     */
    public function items(string $key): array
    {
        $items = [];

        foreach ($this->child($key)->data as $index => $item) {
            $items[] = self::from($item, "{$this->path}.{$key}.{$index}");
        }

        return $items;
    }

    public function int(string $key): int
    {
        return $this->intOrNull($key) ?? throw $this->missing($key, 'a number');
    }

    public function intOrNull(string $key): ?int
    {
        $value = $this->data[$key] ?? null;

        return is_int($value) || is_float($value) ? (int) round($value) : null;
    }

    public function string(string $key): string
    {
        return $this->stringOrNull($key) ?? throw $this->missing($key, 'text');
    }

    public function stringOrNull(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * The API writes booleans as true/false in some places and 1/0 in others.
     */
    public function bool(string $key): bool
    {
        $value = $this->data[$key] ?? null;

        return match (true) {
            is_bool($value) => $value,
            is_int($value) => $value === 1,
            default => throw $this->missing($key, 'true or false'),
        };
    }

    private function missing(string $key, string $expected): GatewayUnavailable
    {
        return new GatewayUnavailable("Unexpected answer from the review platform: {$this->path}.{$key} should be {$expected}.");
    }
}
