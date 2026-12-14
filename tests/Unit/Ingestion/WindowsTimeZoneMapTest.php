<?php

declare(strict_types=1);

use App\Ingestion\Support\WindowsTimeZoneMap;
use Carbon\CarbonImmutable;

/**
 * CDS's 48 cities (CityCountrySeeder), the Windows zone CDS gives each, and the city's
 * own IANA zone, to check the mapped zone has the same offsets in winter and summer.
 */
dataset('cds cities', [
    'Copenhagen' => ['Romance Standard Time', 'Europe/Copenhagen'],
    'Aarhus' => ['Romance Standard Time', 'Europe/Copenhagen'],
    'Billund' => ['Romance Standard Time', 'Europe/Copenhagen'],
    'Amsterdam' => ['W. Europe Standard Time', 'Europe/Amsterdam'],
    'Barcelona' => ['Romance Standard Time', 'Europe/Madrid'],
    'Basel' => ['W. Europe Standard Time', 'Europe/Zurich'],
    'Belgrade' => ['Central Europe Standard Time', 'Europe/Belgrade'],
    'Bergen' => ['W. Europe Standard Time', 'Europe/Oslo'],
    'Berlin' => ['W. Europe Standard Time', 'Europe/Berlin'],
    'Brussels' => ['Romance Standard Time', 'Europe/Brussels'],
    'Budapest' => ['Central Europe Standard Time', 'Europe/Budapest'],
    'Crete' => ['GTB Standard Time', 'Europe/Athens'],
    'Doha' => ['Arab Standard Time', 'Asia/Qatar'],
    'Dubai' => ['Arabian Standard Time', 'Asia/Dubai'],
    'Dublin' => ['GMT Standard Time', 'Europe/Dublin'],
    'Edinburgh' => ['GMT Standard Time', 'Europe/London'],
    'Florence' => ['W. Europe Standard Time', 'Europe/Rome'],
    'Frankfurt' => ['W. Europe Standard Time', 'Europe/Berlin'],
    'Geneva' => ['W. Europe Standard Time', 'Europe/Zurich'],
    'Glasgow' => ['GMT Standard Time', 'Europe/London'],
    'Gothenburg' => ['W. Europe Standard Time', 'Europe/Stockholm'],
    'Guernsey' => ['GMT Standard Time', 'Europe/Guernsey'],
    'Hamburg' => ['W. Europe Standard Time', 'Europe/Berlin'],
    'Helsinki' => ['FLE Standard Time', 'Europe/Helsinki'],
    'Leeds' => ['GMT Standard Time', 'Europe/London'],
    'Leipzig' => ['W. Europe Standard Time', 'Europe/Berlin'],
    'Lisbon' => ['GMT Standard Time', 'Europe/Lisbon'],
    'London' => ['GMT Standard Time', 'Europe/London'],
    'Lyon' => ['Romance Standard Time', 'Europe/Paris'],
    'Madrid' => ['Romance Standard Time', 'Europe/Madrid'],
    'Malaga' => ['Romance Standard Time', 'Europe/Madrid'],
    'Milan' => ['W. Europe Standard Time', 'Europe/Rome'],
    'Montpellier' => ['Romance Standard Time', 'Europe/Paris'],
    'Munich' => ['W. Europe Standard Time', 'Europe/Berlin'],
    'Oslo' => ['W. Europe Standard Time', 'Europe/Oslo'],
    'Paris' => ['Romance Standard Time', 'Europe/Paris'],
    'Prague' => ['Central Europe Standard Time', 'Europe/Prague'],
    'Reykjavik' => ['Greenwich Standard Time', 'Atlantic/Reykjavik'],
    'Rome' => ['W. Europe Standard Time', 'Europe/Rome'],
    'Stavanger' => ['W. Europe Standard Time', 'Europe/Oslo'],
    'Stockholm' => ['W. Europe Standard Time', 'Europe/Stockholm'],
    'Thessaloniki' => ['GTB Standard Time', 'Europe/Athens'],
    'Tromso' => ['W. Europe Standard Time', 'Europe/Oslo'],
    'Trondheim' => ['W. Europe Standard Time', 'Europe/Oslo'],
    'Tunis' => ['W. Central Africa Standard Time', 'Africa/Tunis'],
    'Vienna' => ['W. Europe Standard Time', 'Europe/Vienna'],
    'Warsaw' => ['Central European Standard Time', 'Europe/Warsaw'],
    'Zurich' => ['W. Europe Standard Time', 'Europe/Zurich'],
]);

it('maps the zone of every CDS city to an IANA zone with the city\'s offsets', function (string $windowsId, string $cityZone): void {
    $iana = WindowsTimeZoneMap::toIana($windowsId);

    expect($iana)->not->toBeNull();

    foreach (['2026-01-15 12:00', '2026-07-15 12:00'] as $moment) {
        expect(CarbonImmutable::parse($moment, 'UTC')->setTimezone((string) $iana)->utcOffset())
            ->toBe(CarbonImmutable::parse($moment, 'UTC')->setTimezone($cityZone)->utcOffset());
    }
})->with('cds cities');

it('returns null for an unknown zone', function (string $windowsId): void {
    expect(WindowsTimeZoneMap::toIana($windowsId))->toBeNull();
})->with(['Mars Standard Time', 'Europe/Paris', '', 'romance standard time']);

it('maps only to zones PHP knows', function (): void {
    foreach (WindowsTimeZoneMap::all() as $iana) {
        expect(fn (): DateTimeZone => new DateTimeZone($iana))->not->toThrow(Exception::class);
    }
});
