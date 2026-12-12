<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

/**
 * e-conomic's filter syntax (field$operator:value). Characters with a meaning in the
 * syntax are escaped with "$" inside the value; URL encoding happens later, in the client.
 */
final class EconomicFilter
{
    private const array SPECIAL = ['$', '(', ')', '*', ',', '[', ']'];

    public static function eq(string $field, string $value): string
    {
        return $field.'$eq:'.self::escape($value);
    }

    public static function like(string $field, string $value): string
    {
        return $field.'$like:'.self::escape($value);
    }

    public static function escape(string $value): string
    {
        // strtr() replaces in one pass, so the "$" it adds is never escaped again.
        return strtr($value, array_combine(self::SPECIAL, array_map(fn (string $char): string => '$'.$char, self::SPECIAL)));
    }
}
