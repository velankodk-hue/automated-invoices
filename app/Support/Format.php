<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * Danish display formats used across the UI. Values are stored as minor units
 * and UTC; conversion to what people see happens only here.
 */
final class Format
{
    public const string EMPTY = '—';

    /**
     * 123456 EUR → "1.234,56". No floats: brick/money knows each currency's decimals.
     */
    public static function amount(int $minor, string $currency): string
    {
        $decimal = Money::ofMinor($minor, mb_strtoupper($currency))->getAmount();
        $isNegative = $decimal->isNegative();
        [$whole, $fraction] = array_pad(explode('.', (string) $decimal->abs()), 2, '');

        $grouped = implode('.', str_split(strrev($whole), 3));
        $formatted = strrev($grouped).($fraction === '' ? '' : ','.$fraction);

        return ($isNegative ? '-' : '').$formatted;
    }

    /**
     * 123456 EUR → "1.234,56 EUR".
     */
    public static function money(int $minor, string $currency): string
    {
        return self::amount($minor, $currency).' '.mb_strtoupper($currency);
    }

    /**
     * A UTC moment shown as dd.mm.yy in the display time zone.
     */
    public static function date(?CarbonInterface $utc): string
    {
        return self::inDisplayZone($utc, 'd.m.y');
    }

    /**
     * A UTC moment shown as dd.mm.yy HH:mm in the display time zone.
     */
    public static function datetime(?CarbonInterface $utc): string
    {
        return self::inDisplayZone($utc, 'd.m.y H:i');
    }

    public static function displayTimezone(): string
    {
        $timezone = config('app.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'UTC';
    }

    private static function inDisplayZone(?CarbonInterface $utc, string $pattern): string
    {
        if (! $utc instanceof CarbonInterface) {
            return self::EMPTY;
        }

        return $utc->toImmutable()->setTimezone(self::displayTimezone())->format($pattern);
    }
}
