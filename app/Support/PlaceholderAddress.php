<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Address text that names no place ("As directed", "TbC"…). Shared by the transformers,
 * which flag such locations, and the country resolver, which never resolves or caches them.
 */
final class PlaceholderAddress
{
    /** Compared trimmed and lower-cased. */
    public const array VALUES = ['as directed', 'tbc', 'tba', 'n/a', '', '-'];

    public static function is(string $address): bool
    {
        return in_array(AddressHash::normalize($address), self::VALUES, true);
    }
}
