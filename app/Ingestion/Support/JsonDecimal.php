<?php

declare(strict_types=1);

namespace App\Ingestion\Support;

/**
 * A JSON number (decoded as int or float) or numeric string written out as an exact
 * decimal string, for brick/money. Floats use the shortest representation that reads back
 * as the same number (serialize_precision -1), so 85.1 stays "85.1"; no arithmetic.
 */
final class JsonDecimal
{
    public static function toString(mixed $value): ?string
    {
        return match (true) {
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            is_string($value) && is_numeric(trim($value)) => trim($value),
            default => null,
        };
    }
}
