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
        $collapsed = (string) preg_replace('/\s+/u', ' ', mb_strtolower($text));

        return trim((string) preg_replace('/\s+/', ' ', Str::ascii($collapsed)));
    }
}
