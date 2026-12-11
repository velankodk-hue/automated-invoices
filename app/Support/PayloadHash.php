<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Hash of a payload in a canonical form. MySQL reorders the keys of stored JSON, so the
 * hash is always computed in PHP from the decoded array, never from the stored column.
 */
final class PayloadHash
{
    /**
     * @param  array<array-key, mixed>  $payload  any decoded JSON; values are not inspected
     */
    public static function of(array $payload): string
    {
        return hash('sha256', json_encode(
            self::canonical($payload),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * Sorts object keys at every level. Lists keep their order: it carries meaning (stops).
     *
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonical($item);
            }
        }

        return $value;
    }
}
