<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Links an address on an item location to its cached country. Case and spacing differences
 * give the same hash; spelling differences (accents, punctuation) do not.
 */
final class AddressHash
{
    public static function of(string $address): string
    {
        return hash('sha256', self::normalize($address));
    }

    public static function normalize(string $address): string
    {
        // Collapse before trimming: trim() alone leaves a non-breaking space at the ends.
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($address)));
    }
}
