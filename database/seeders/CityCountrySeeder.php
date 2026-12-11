<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CityCountry;
use App\Models\Source;
use App\Support\TextNormalizer;
use Illuminate\Database\Seeder;

/**
 * CDS's operating cities and their countries: the fallback when no address on a hire
 * resolves (docs/cds-data-findings.md F5). Existing rows are left as they are.
 */
final class CityCountrySeeder extends Seeder
{
    /** @var array<string, string> city => ISO 3166-1 alpha-2 */
    public const array CDS_CITIES = [
        'Copenhagen' => 'DK', 'Aarhus' => 'DK', 'Billund' => 'DK', 'Amsterdam' => 'NL',
        'Barcelona' => 'ES', 'Basel' => 'CH', 'Belgrade' => 'RS', 'Bergen' => 'NO',
        'Berlin' => 'DE', 'Brussels' => 'BE', 'Budapest' => 'HU', 'Crete' => 'GR',
        'Doha' => 'QA', 'Dubai' => 'AE', 'Dublin' => 'IE', 'Edinburgh' => 'GB',
        'Florence' => 'IT', 'Frankfurt' => 'DE', 'Geneva' => 'CH', 'Glasgow' => 'GB',
        'Gothenburg' => 'SE', 'Guernsey' => 'GG', 'Hamburg' => 'DE', 'Helsinki' => 'FI',
        'Leeds' => 'GB', 'Leipzig' => 'DE', 'Lisbon' => 'PT', 'London' => 'GB',
        'Lyon' => 'FR', 'Madrid' => 'ES', 'Malaga' => 'ES', 'Milan' => 'IT',
        'Montpellier' => 'FR', 'Munich' => 'DE', 'Oslo' => 'NO', 'Paris' => 'FR',
        'Prague' => 'CZ', 'Reykjavik' => 'IS', 'Rome' => 'IT', 'Stavanger' => 'NO',
        'Stockholm' => 'SE', 'Thessaloniki' => 'GR', 'Tromso' => 'NO', 'Trondheim' => 'NO',
        'Tunis' => 'TN', 'Vienna' => 'AT', 'Warsaw' => 'PL', 'Zurich' => 'CH',
    ];

    public function run(): void
    {
        $source = Source::query()->where('key', CdsSourceSeeder::KEY)->firstOrFail();

        foreach (self::CDS_CITIES as $city => $countryCode) {
            CityCountry::query()->firstOrCreate(
                ['source_id' => $source->id, 'city_normalized' => TextNormalizer::normalize($city)],
                ['country_code' => $countryCode],
            );
        }
    }
}
