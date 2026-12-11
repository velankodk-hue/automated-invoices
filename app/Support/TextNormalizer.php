<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Lookup form of a place name: lower-case, accents folded, single spaces.
 * "Zürich" and "  ZURICH " both become "zurich"; "København" becomes "kobenhavn".
 */
final class TextNormalizer
{
    public static function normalize(string $text): string
    {
        $folded = Str::ascii(mb_strtolower(trim($text)));

        return (string) preg_replace('/\s+/', ' ', $folded);
    }
}
