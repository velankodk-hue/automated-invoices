<?php

declare(strict_types=1);

use App\Services\Economic\Support\EconomicAmount;
use App\Services\Economic\Support\EconomicJson;

it('writes amounts as JSON numbers with exactly two decimals from minor units', function (int $minor, string $expected): void {
    $json = EconomicJson::encode(['unitNetPrice' => EconomicAmount::fromMinor($minor, 'EUR')]);

    expect($json)->toBe('{"unitNetPrice":'.$expected.'}');
})->with([
    '135.00' => [13_500, '135.00'],
    'cents' => [10_405, '104.05'],
    'zero' => [0, '0.00'],
    'negative' => [-1_250, '-12.50'],
    'large' => [123_456_789_01, '123456789.01'],
]);

it('replaces only its own amount markers, never look-alike text', function (): void {
    $json = EconomicJson::encode([
        'description' => 'economic-amount-x:1.00',
        'lines' => [['unitNetPrice' => EconomicAmount::fromMinor(100, 'EUR')]],
    ]);

    expect($json)->toBe('{"description":"economic-amount-x:1.00","lines":[{"unitNetPrice":1.00}]}');
});

it('reads amounts as exact decimal strings, never floats', function (): void {
    $decoded = EconomicJson::decode('{"netAmountInBaseCurrency": 1009.11, "netAmount":135, "vatAmount":-0.1,"exchangeRate":747.486442, "draftInvoiceNumber": 1}');

    expect($decoded)->toBe([
        'netAmountInBaseCurrency' => '1009.11',
        'netAmount' => '135',
        'vatAmount' => '-0.1',
        'exchangeRate' => '747.486442',
        'draftInvoiceNumber' => 1,
    ]);
});

it('leaves an amount key inside a string value alone', function (): void {
    expect(EconomicJson::decode('{"description":"\"netAmount\": 5,"}'))->toBe(['description' => '"netAmount": 5,']);
});
