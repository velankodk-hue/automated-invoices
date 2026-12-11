<?php

declare(strict_types=1);

use App\Support\Money;

it('turns minor units into money and back', function (string $currency): void {
    $money = Money::fromMinor(42_500, $currency);

    expect((string) $money->getAmount())->toBe('425.00')
        ->and($money->getCurrency()->getCurrencyCode())->toBe($currency)
        ->and(Money::toMinor('425.00', $currency))->toBe(42_500);
})->with(['EUR', 'DKK']);

it('converts decimal strings to minor units, rounding half-up to the cent', function (string $decimal, int $minor): void {
    expect(Money::toMinor($decimal, 'EUR'))->toBe($minor);
})->with([
    ['425.00', 42_500],
    ['425', 42_500],
    ['0.005', 1],
    ['0.004', 0],
    ['85.125', 8_513],
    ['-0.005', -1],
]);

it('takes a percentage in basis points, rounding half-up to the cent', function (int $minor, int $basisPoints, int $expected): void {
    expect(Money::percentageOfMinor($minor, $basisPoints))->toBe($expected);
})->with([
    '4% of 425.00' => [42_500, 400, 1_700],
    '4% of 437.30 (17.492 rounds down)' => [43_730, 400, 1_749],
    '4% of 437.50' => [43_750, 400, 1_750],
    '0.5% of 1.00 (0.5 cent rounds up)' => [100, 50, 1],
    '4% of 100.00' => [10_000, 400, 400],
]);
