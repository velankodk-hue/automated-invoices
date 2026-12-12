<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use App\Services\Economic\Exceptions\UnexpectedEconomicResponseException;

/**
 * Typed reads from one decoded e-conomic object (dot paths allowed). A missing or mistyped
 * required field throws, so a changed API fails loudly instead of creating wrong data.
 */
final readonly class Fields
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public function __construct(public array $data) {}

    public function int(string $path): int
    {
        return $this->nullableInt($path) ?? throw $this->missing($path);
    }

    public function nullableInt(string $path): ?int
    {
        $value = data_get($this->data, $path);

        return match (true) {
            $value === null => null,
            is_int($value) => $value,
            is_string($value) && preg_match('/^-?\d+$/', $value) === 1 => (int) $value,
            default => throw $this->missing($path),
        };
    }

    public function string(string $path): string
    {
        return $this->nullableString($path) ?? throw $this->missing($path);
    }

    public function nullableString(string $path): ?string
    {
        $value = data_get($this->data, $path);

        return match (true) {
            $value === null => null,
            is_string($value) => $value,
            is_int($value) => (string) $value,
            default => throw $this->missing($path),
        };
    }

    /**
     * A decimal kept as a string by EconomicJson::decode().
     */
    public function decimal(string $path): string
    {
        $value = $this->string($path);

        if (! is_numeric($value)) {
            throw $this->missing($path);
        }

        return $value;
    }

    public function bool(string $path, bool $default = false): bool
    {
        $value = data_get($this->data, $path);

        return is_bool($value) ? $value : $default;
    }

    private function missing(string $path): UnexpectedEconomicResponseException
    {
        return new UnexpectedEconomicResponseException(sprintf('e-conomic sent no usable "%s".', $path));
    }
}
