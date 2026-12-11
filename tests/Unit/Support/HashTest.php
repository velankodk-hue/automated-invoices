<?php

declare(strict_types=1);

use App\Support\AddressHash;
use App\Support\PayloadHash;
use App\Support\TextNormalizer;

it('hashes the same payload the same way whatever the key order', function (): void {
    $a = ['hire' => ['hire_ref' => 'H1699', 'stops' => [['stop_no' => 1, 'address' => 'Nyhavn']]], 'client' => ['client_code' => 'DCP']];
    $b = ['client' => ['client_code' => 'DCP'], 'hire' => ['stops' => [['address' => 'Nyhavn', 'stop_no' => 1]], 'hire_ref' => 'H1699']];

    expect(PayloadHash::of($a))->toBe(PayloadHash::of($b))
        ->and(PayloadHash::of($a))->toMatch('/^[0-9a-f]{64}$/');
});

it('changes the hash when a value changes', function (): void {
    expect(PayloadHash::of(['amount' => '425.00']))->not->toBe(PayloadHash::of(['amount' => '425.01']));
});

it('keeps list order significant', function (): void {
    expect(PayloadHash::of(['stops' => ['Nyhavn', 'Kastrup']]))->not->toBe(PayloadHash::of(['stops' => ['Kastrup', 'Nyhavn']]));
});

it('hashes unicode and slashes unescaped', function (): void {
    expect(PayloadHash::of(['city' => 'København/Kastrup']))
        ->toBe(hash('sha256', '{"city":"København/Kastrup"}'));
});

it('hashes addresses regardless of case and spacing', function (): void {
    expect(AddressHash::of("  Kastrup Airport,\tKastrup,  DENMARK, 2770 "))
        ->toBe(AddressHash::of('kastrup airport, kastrup, denmark, 2770'))
        ->and(AddressHash::of("\u{00A0}Kastrup\u{00A0}"))->toBe(AddressHash::of('kastrup'))
        ->and(AddressHash::of('Kastrup'))->not->toBe(AddressHash::of('Kastrüp'));
});

it('normalises place names for lookups', function (string $input, string $expected): void {
    expect(TextNormalizer::normalize($input))->toBe($expected);
})->with([
    ['Zürich', 'zurich'],
    ['  København ', 'kobenhavn'],
    ['Tromsø', 'tromso'],
    ['Málaga', 'malaga'],
    ['Reykjavík', 'reykjavik'],
    ['Frankfurt  am   Main', 'frankfurt am main'],
    ["\u{00A0}Zürich\u{00A0}", 'zurich'],
]);
