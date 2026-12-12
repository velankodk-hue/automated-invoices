<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use App\Support\Money;

/**
 * An amount on its way to e-conomic. EconomicJson::encode() writes it as a bare JSON
 * number with the currency's decimals ("135.00"), built from minor units without floats.
 */
final readonly class EconomicAmount
{
    private function __construct(public string $decimal) {}

    public static function fromMinor(int $minor, string $currency): self
    {
        return new self((string) Money::fromMinor($minor, $currency)->getAmount());
    }
}
