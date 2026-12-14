<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The form place names are compared in: TextNormalizer's (lower-case, accents folded), with
 * every run of punctuation or spaces turned into one space. "Copenhagen Airport (CPH)," becomes
 * "copenhagen airport cph"; "U.K." becomes "u k". Matching is by whole words only.
 */
final class MatchText
{
    public static function of(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', TextNormalizer::normalize($text)));
    }

    /**
     * Whether $needle (already in match form) occurs in $haystack (already in match form) as
     * whole words: "kastrup" is in "6 lufthavnsboulevarden kastrup", "hel" is not in "helsinki".
     */
    public static function containsWords(string $haystack, string $needle): bool
    {
        return $needle !== '' && str_contains(' '.$haystack.' ', ' '.$needle.' ');
    }

    /**
     * Byte offset of the last whole-word occurrence, or null; used to let the rightmost match win.
     */
    public static function lastPosition(string $haystack, string $needle): ?int
    {
        if ($needle === '') {
            return null;
        }

        $position = strrpos(' '.$haystack.' ', ' '.$needle.' ');

        return $position === false ? null : $position;
    }
}
