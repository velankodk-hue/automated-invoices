<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\PlaceAlias;
use App\Support\TextNormalizer;
use Illuminate\Database\Seeder;

/**
 * Airports and cities that appear in CDS addresses without a country (docs/cds-data-findings.md
 * F5). Only missing aliases are added: an alias edited or switched off in Settings → Addresses
 * is never changed or switched back on. Three-letter codes only match in upper case or in
 * brackets (see CountryResolver).
 */
final class PlaceAliasSeeder extends Seeder
{
    /** @var array<string, array{0: string, 1: string}> alias => [country, note] */
    public const array ALIASES = [
        'cph' => ['DK', 'Copenhagen Airport (IATA)'],
        'kastrup' => ['DK', 'Copenhagen Airport, Kastrup'],
        'copenhagen' => ['DK', 'Copenhagen, English name'],
        'kobenhavn' => ['DK', 'København'],
        'kobenhavns lufthavn' => ['DK', 'Copenhagen Airport, Danish name'],
        'billund' => ['DK', 'Billund and Billund Airport'],
        'aarhus' => ['DK', 'Aarhus'],
        'zrh' => ['CH', 'Zurich Airport (IATA)'],
        'zurich' => ['CH', 'Zurich / Zürich'],
        'zurich airport' => ['CH', 'Zurich Airport'],
        'arlanda' => ['SE', 'Stockholm Arlanda Airport'],
        'gardermoen' => ['NO', 'Oslo Airport, Gardermoen'],
        'osl' => ['NO', 'Oslo Airport (IATA)'],
        'kef' => ['IS', 'Keflavík Airport (IATA)'],
        'hel' => ['FI', 'Helsinki Airport (IATA)'],
        'vantaa' => ['FI', 'Vantaa, Helsinki Airport'],
        'bud' => ['HU', 'Budapest Airport (IATA)'],
        'ory' => ['FR', 'Paris Orly Airport (IATA)'],
        'cdg' => ['FR', 'Paris Charles de Gaulle Airport (IATA)'],
        'dub' => ['IE', 'Dublin Airport (IATA)'],
        'lhr' => ['GB', 'London Heathrow Airport (IATA)'],
        'heathrow' => ['GB', 'London Heathrow Airport'],
        'gatwick' => ['GB', 'London Gatwick Airport'],
    ];

    public function run(): void
    {
        foreach (self::ALIASES as $alias => [$countryCode, $note]) {
            PlaceAlias::query()->firstOrCreate(
                ['alias_normalized' => TextNormalizer::normalize($alias)],
                ['country_code' => $countryCode, 'note' => $note],
            );
        }
    }
}
