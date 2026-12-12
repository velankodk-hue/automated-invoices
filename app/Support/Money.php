<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money as BrickMoney;

/**
 * Money is stored as integer minor units (cents) next to a char(3) currency. This is the
 * one place that converts between those integers, decimal strings and Brick\Money, always
 * rounding half-up to the cent (docs/decisions-log.md, "4% rounding").
 */
final class Money
{
    public static function fromMinor(int $minor, string $currency): BrickMoney
    {
        return BrickMoney::ofMinor($minor, $currency);
    }

    /**
     * A decimal string from a source, e.g. CDS "425.00", in minor units of $currency.
     */
    public static function toMinor(string $decimal, string $currency): int
    {
        return BrickMoney::of($decimal, $currency, roundingMode: RoundingMode::HalfUp)
            ->getMinorAmount()
            ->toInt();
    }

    /**
     * $basisPoints of $minor (400 = 4%), rounded half-up to whole minor units.
     */
    public static function percentageOfMinor(int $minor, int $basisPoints): int
    {
        return BigDecimal::of($minor)
            ->multipliedBy($basisPoints)
            ->dividedBy(10_000, 0, RoundingMode::HalfUp)
            ->toInt();
    }

    /**
     * A percentage as typed ("4", "2.5", "4,25") in basis points (400, 250, 425). At most
     * two decimals, so the conversion is exact.
     */
    public static function percentToBasisPoints(string $percent): int
    {
        return BigDecimal::of(str_replace(',', '.', trim($percent)))
            ->multipliedBy(100)
            ->toScale(0)
            ->toInt();
    }

    /**
     * Basis points for display: 400 → "4", 250 → "2.5".
     */
    public static function basisPointsToPercent(int $basisPoints): string
    {
        return (string) BigDecimal::ofUnscaledValue($basisPoints, 2)->strippedOfTrailingZeros();
    }
}
