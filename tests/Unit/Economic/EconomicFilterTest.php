<?php

declare(strict_types=1);

use App\Services\Economic\Support\EconomicFilter;

it('escapes e-conomic filter characters in the value with $', function (string $value, string $expected): void {
    expect(EconomicFilter::eq('name', $value))->toBe('name$eq:'.$expected);
})->with([
    'plain' => ['Flux Tours', 'Flux Tours'],
    'ampersand is not special' => ['A & B', 'A & B'],
    'dollar' => ['$x', '$$x'],
    'brackets, comma, star' => ['A (test), [b]*', 'A $(test$)$, $[b$]$*'],
]);

it('builds a like filter', function (): void {
    expect(EconomicFilter::like('name', 'Flux'))->toBe('name$like:Flux');
});
