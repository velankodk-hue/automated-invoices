<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Geo\CountryNames;
use Collator;

/**
 * Countries for a select: ISO code => name in the current UI language, sorted by name.
 */
final class CountryOptions
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $locale = app()->getLocale();
        $options = [];

        foreach (CountryNames::CODES as $code) {
            $options[$code] = CountryNames::label($code, $locale);
        }

        $collator = new Collator($locale);
        uasort($options, static fn (string $a, string $b): int => (int) $collator->compare($a, $b));

        return $options;
    }

    /** "Denmark (DK)", or the code alone for an unknown one. */
    public static function label(?string $code): string
    {
        if ($code === null || $code === '') {
            return Format::EMPTY;
        }

        return CountryNames::isCode($code) ? CountryNames::label($code).' ('.$code.')' : $code;
    }
}
