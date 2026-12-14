<?php

declare(strict_types=1);

use App\Enums\CountrySource;
use App\Enums\ResolutionMethod;
use App\Models\AddressCountryCache;
use App\Models\DanishPostcode;
use App\Models\PlaceAlias;
use App\Services\Geo\CountryResolver;
use App\Support\AddressHash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * @return array<string, array{0: string, 1: string}>
 */
function fixtureAddresses(): array
{
    /** @var array{cases: list<array{address: string, expected: string}>} $data */
    $data = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/cds/addresses.json'), true, flags: JSON_THROW_ON_ERROR);
    $cases = [];

    foreach ($data['cases'] as $index => $case) {
        $cases[sprintf('#%02d %s', $index + 1, mb_substr($case['address'], 0, 50))] = [$case['address'], $case['expected']];
    }

    return $cases;
}

it('resolves every real CDS address to the expected country', function (string $address, string $expected): void {
    geoReferenceData();

    expect(app(CountryResolver::class)->resolve($address)->countryCode ?? 'unresolved')->toBe($expected);
})->with(fixtureAddresses());

it('takes the rightmost segment that names a country', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Hotel Norge, Torvet 1, Bergen, Norway, 5014');

    expect($resolution->countryCode)->toBe('NO')
        ->and($resolution->method)->toBe(ResolutionMethod::CountryName)
        ->and($resolution->confidence)->toBe(CountryResolver::CONFIDENCE_COUNTRY_NAME);
});

it('keeps the rightmost country but lowers the confidence when two segments name different countries', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Malmö Hyllie, Sweden, Øresundsbroen, Denmark');

    expect($resolution->countryCode)->toBe('DK')
        ->and($resolution->confidence)->toBe(CountryResolver::CONFIDENCE_COUNTRY_NAME_CONFLICT);
});

it('reads local spellings of country names', function (string $address, string $expected): void {
    geoReferenceData();

    expect(app(CountryResolver::class)->resolve($address)->countryCode)->toBe($expected);
})->with([
    'Danmark' => ['Strandvejen 1, Hellerup, DANMARK', 'DK'],
    'Norge' => ['Karl Johans gate 31, Oslo, norge', 'NO'],
    'Türkiye' => ['Istanbul Airport, Arnavutköy, Türkiye', 'TR'],
    'U.K.' => ['10 Downing Street, London, U.K.', 'GB'],
]);

it('treats a country name in the first of three segments as weak, so an alias for another country wins', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Hotel Danmark, Edvard Munchs veg, Gardermoen');

    expect($resolution->countryCode)->toBe('NO')
        ->and($resolution->method)->toBe(ResolutionMethod::Alias);
});

it('treats a country name in the first of three segments as weak, so a Danish postcode and town win', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Hotel Norge, Vesterbrogade 1, 1620 København V');

    expect($resolution->countryCode)->toBe('DK')
        ->and($resolution->method)->toBe(ResolutionMethod::PostcodeTown)
        ->and($resolution->evidence)->toBe('1620 kobenhavn v');
});

it('keeps a weak country name when nothing else names a place', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Hotel Danmark, Somewhere Street 1, Unknown Town');

    expect($resolution->countryCode)->toBe('DK')
        ->and($resolution->confidence)->toBe(CountryResolver::CONFIDENCE_COUNTRY_NAME_WEAK);
});

it('lets a Danish postcode and town win over a country name inside a street or venue name', function (string $address, string $method): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve($address);

    expect($resolution->countryCode)->toBe('DK')
        ->and($resolution->method?->value)->toBe($method);
})->with([
    'Grønland is a street in København Ø' => ['Grønland 2, 2100 København', 'postcode_town'],
    'Island Brygge, misspelt' => ['Island Brygge 5, 2300 København S', 'postcode_town'],
    'a road named after a country' => ['Jordan Road 5, 2770 Kastrup', 'postcode_town'],
    'a hotel named after a country' => ['Hotel Sverige, Copenhagen', 'alias'],
]);

it('treats a country name sharing its segment with other words as weak', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Restaurant Kina, Vesterbrogade 1');

    expect($resolution->countryCode)->toBe('CN')
        ->and($resolution->confidence)->toBe(CountryResolver::CONFIDENCE_COUNTRY_NAME_WEAK);
});

it('keeps a country name strong when its segment holds only postcodes besides', function (string $address, string $expected): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve($address);

    expect($resolution->countryCode)->toBe($expected)
        ->and($resolution->confidence)->toBe(CountryResolver::CONFIDENCE_COUNTRY_NAME);
})->with([
    ['Budapest, Atempo Residence Apartments, Klapka u. 4-6, 1134 Hungary', 'HU'],
    ['Hohestrasse 86, Zollikon, 8702 Switzerland, Zollikon, 8702', 'CH'],
    ['The Croke Park Hotel, Jones Road, Drumcondra, Dublin 3, Ireland, D03 E5Y8', 'IE'],
]);

it('places a Danish postcode only together with its town', function (string $address, ?string $expected): void {
    geoReferenceData();

    expect(app(CountryResolver::class)->resolve($address)->countryCode)->toBe($expected);
})->with([
    'postcode and town' => ['Lufthavnsboulevarden 6, 2770 Kastrup', 'DK'],
    'district town without its letter' => ['Borgergade 11, 1123 København', 'DK'],
    'postcode alone' => ['Klapka u. 4-6, 1134', null],
    'postcode with another town' => ['Hans Gaarders Veg 95, 2060 Gardemoen', null],
]);

it('finds a country from an alias when the address names none', function (): void {
    geoReferenceData();

    $resolution = app(CountryResolver::class)->resolve('Zurich Airport; Arrival airport. Buffer time 45 minutes requested.');

    expect($resolution->countryCode)->toBe('CH')
        ->and($resolution->method)->toBe(ResolutionMethod::Alias)
        ->and($resolution->evidence)->toBe('zurich airport');
});

it('counts a three-letter airport code only in capitals or in brackets', function (string $address, ?string $expected): void {
    geoReferenceData();

    expect(app(CountryResolver::class)->resolve($address)->countryCode)->toBe($expected);
})->with([
    'Danish word "hel"' => ['Hel dag, as directed', null],
    'code in brackets' => ['Helsinki Airport (HEL)', 'FI'],
    'lower case in brackets' => ['Arrivals hall (hel)', 'FI'],
    'capitals' => ['Terminal 2, HEL', 'FI'],
    'an address all in capitals' => ['HEL DAG, AS DIRECTED', null],
    'brackets in an address all in capitals' => ['HELSINKI AIRPORT (HEL)', 'FI'],
]);

it('lets a manual country win over the rules', function (): void {
    geoReferenceData();
    $address = 'Copenhagen Airport, Kastrup, Denmark, 2770';
    AddressCountryCache::factory()->manual()->create([
        'address_hash' => AddressHash::of($address),
        'normalized_address' => AddressHash::normalize($address),
        'country_code' => 'SE',
    ]);

    $resolution = app(CountryResolver::class)->resolve($address);

    expect($resolution->countryCode)->toBe('SE')
        ->and($resolution->method)->toBe(ResolutionMethod::Manual);
});

it('caches a rule result with the resolver version', function (): void {
    geoReferenceData();
    $resolver = app(CountryResolver::class);

    $resolver->resolve('Grand Hotel, Oslo, Norge, 0159');

    $row = AddressCountryCache::query()->sole();
    expect($row->country_code)->toBe('NO')
        ->and($row->source)->toBe(CountrySource::Rule)
        ->and($row->method)->toBe(ResolutionMethod::CountryName)
        ->and($row->evidence)->toBe('norge')
        ->and($row->resolver_version)->toBe($resolver->version());
});

it('never caches a placeholder or an unresolved address', function (): void {
    geoReferenceData();

    app(CountryResolver::class)->resolveMany(['As directed', 'TbC', 'Somewhere without a country']);

    expect(AddressCountryCache::query()->count())->toBe(0);
});

it('recomputes rule results from an older version but keeps manual ones', function (): void {
    geoReferenceData();
    $rule = 'Grand Hotel, Oslo, Norge, 0159';
    $manual = 'Hotel Kämp, Helsinki, Finland';
    AddressCountryCache::factory()->create([
        'address_hash' => AddressHash::of($rule),
        'normalized_address' => AddressHash::normalize($rule),
        'country_code' => 'SE',
        'resolver_version' => 'rules-0:old',
    ]);
    AddressCountryCache::factory()->manual()->create([
        'address_hash' => AddressHash::of($manual),
        'normalized_address' => AddressHash::normalize($manual),
        'country_code' => 'EE',
    ]);
    $resolver = app(CountryResolver::class);

    $results = $resolver->resolveMany([$rule, $manual]);

    expect($results[AddressHash::of($rule)]->countryCode)->toBe('NO')
        ->and($results[AddressHash::of($manual)]->countryCode)->toBe('EE')
        ->and(AddressCountryCache::query()->where('address_hash', AddressHash::of($rule))->value('resolver_version'))->toBe($resolver->version())
        ->and(AddressCountryCache::query()->where('address_hash', AddressHash::of($manual))->value('country_code'))->toBe('EE');
});

it('never overwrites a manual country that is saved while a batch is being resolved', function (): void {
    geoReferenceData();
    $address = 'Grand Hotel, Oslo, Norge, 0159';
    $hash = AddressHash::of($address);
    $inserted = false;

    // A staff choice lands between the resolver reading the cache and writing to it.
    DB::listen(function ($query) use (&$inserted, $address, $hash): void {
        if (! $inserted && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'address_country_cache')) {
            $inserted = true;
            AddressCountryCache::factory()->manual()->create([
                'address_hash' => $hash,
                'normalized_address' => AddressHash::normalize($address),
                'country_code' => 'SE',
            ]);
        }
    });
    app(CountryResolver::class)->resolveMany([$address]);

    $row = AddressCountryCache::query()->where('address_hash', $hash)->sole();
    expect($inserted)->toBeTrue()
        ->and($row->source)->toBe(CountrySource::Manual)
        ->and($row->country_code)->toBe('SE')
        ->and($row->method)->toBe(ResolutionMethod::Manual)
        ->and($row->resolver_version)->toBeNull();
});

it('keeps the version when an unchanged postcode file is loaded again', function (): void {
    geoReferenceData();
    $before = (new CountryResolver)->version();

    $this->travel(1)->hours();
    (new Database\Seeders\DanishPostcodeSeeder)->run();

    expect((new CountryResolver)->version())->toBe($before);
});

it('reuses a current rule result without evaluating the address again', function (): void {
    geoReferenceData();
    $address = 'Somewhere Street 1, Faraway';
    $version = app(CountryResolver::class)->version();
    AddressCountryCache::factory()->create([
        'address_hash' => AddressHash::of($address),
        'normalized_address' => AddressHash::normalize($address),
        'country_code' => 'PT',
        'method' => ResolutionMethod::Alias,
        'resolver_version' => $version,
    ]);

    expect(app(CountryResolver::class)->resolve($address)->countryCode)->toBe('PT');
});

it('gives a new version when the aliases or the postcodes change', function (): void {
    geoReferenceData();
    $before = app(CountryResolver::class)->version();

    PlaceAlias::query()->where('alias_normalized', 'billund')->update(['country_code' => 'SE']);
    $afterAlias = (new CountryResolver)->version();
    DanishPostcode::query()->where('postcode', '2770')->delete();
    $afterPostcodes = (new CountryResolver)->version();

    expect($afterAlias)->not->toBe($before)
        ->and($afterPostcodes)->not->toBe($afterAlias);
});

it('ignores a switched-off alias and forgets the rule result it gave', function (): void {
    geoReferenceData();
    $address = 'Zurich Airport; Buffer time 45 minutes';
    app(CountryResolver::class)->resolve($address);
    PlaceAlias::query()->whereIn('alias_normalized', ['zurich', 'zurich airport', 'zrh'])->update(['is_active' => false]);

    $resolution = (new CountryResolver)->resolve($address);

    expect($resolution->isResolved())->toBeFalse()
        ->and(AddressCountryCache::query()->count())->toBe(0);
});

it('resolves a batch with a fixed number of queries and no HTTP', function (): void {
    geoReferenceData();
    Http::preventStrayRequests();
    $addresses = array_map(static fn (array $case): string => $case[0], fixtureAddresses());
    $resolver = new CountryResolver;

    DB::enableQueryLog();
    $resolver->resolveMany($addresses);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Postcodes, aliases, one cache read, one cache write.
    expect($queries)->toBe(4);
});
