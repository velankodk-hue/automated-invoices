<?php

declare(strict_types=1);

use App\Support\Format;
use Carbon\CarbonImmutable;

dataset('amounts', [
    'zero' => [0, 'EUR', '0,00'],
    'cents only' => [5, 'EUR', '0,05'],
    'below a thousand' => [13500, 'EUR', '135,00'],
    'thousands' => [123456, 'EUR', '1.234,56'],
    'millions' => [123456789, 'DKK', '1.234.567,89'],
    'exact thousand' => [100000, 'DKK', '1.000,00'],
    'negative' => [-123456, 'EUR', '-1.234,56'],
    'negative cents' => [-5, 'DKK', '-0,05'],
]);

it('formats minor units in Danish style', function (int $minor, string $currency, string $expected): void {
    expect(Format::amount($minor, $currency))->toBe($expected);
})->with('amounts');

it('appends the currency code', function (): void {
    expect(Format::money(123456, 'EUR'))->toBe('1.234,56 EUR')
        ->and(Format::money(-50, 'dkk'))->toBe('-0,50 DKK');
});

it('respects currencies without decimals', function (): void {
    expect(Format::amount(1234567, 'JPY'))->toBe('1.234.567');
});

dataset('copenhagen', [
    'winter (UTC+1)' => ['2026-01-15 09:30:00', '15.01.26', '15.01.26 10:30'],
    'summer (UTC+2)' => ['2026-07-15 09:30:00', '15.07.26', '15.07.26 11:30'],
    'just before spring forward' => ['2026-03-29 00:59:00', '29.03.26', '29.03.26 01:59'],
    'just after spring forward' => ['2026-03-29 01:00:00', '29.03.26', '29.03.26 03:00'],
    'just before fall back' => ['2026-10-25 00:59:00', '25.10.26', '25.10.26 02:59'],
    'just after fall back' => ['2026-10-25 01:00:00', '25.10.26', '25.10.26 02:00'],
    'crosses midnight into the next day' => ['2026-12-31 23:30:00', '01.01.27', '01.01.27 00:30'],
]);

it('shows UTC values in Copenhagen time', function (string $utc, string $date, string $datetime): void {
    $moment = CarbonImmutable::parse($utc, 'UTC');

    expect(Format::date($moment))->toBe($date)
        ->and(Format::datetime($moment))->toBe($datetime);
})->with('copenhagen');

it('shows a dash for missing dates', function (): void {
    expect(Format::date(null))->toBe('—')
        ->and(Format::datetime(null))->toBe('—');
});
