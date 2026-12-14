<?php

declare(strict_types=1);

use App\Enums\LocationRole;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\FieldError;
use App\Ingestion\Data\LocationData;
use App\Ingestion\Transformers\CdsTransformer;
use App\Models\RawRecord;
use App\Models\Source;

/**
 * A raw record in memory (no database), with the CDS source's EUR default.
 *
 * @param  array<string, mixed>  $raw
 */
function cdsRawRecord(array $raw): RawRecord
{
    $record = new RawRecord(['payload' => $raw]);
    $record->setRelation('source', new Source(['default_currency' => 'EUR']));

    return $record;
}

/**
 * @param  array<string, mixed>  $raw
 */
function transformCds(array $raw): BillableItemData
{
    $result = (new CdsTransformer)->transform(cdsRawRecord($raw));

    expect($result->errors)->toBe([]);

    return $result->item ?? throw new RuntimeException('No item.');
}

/**
 * @param  array<string, mixed>  $raw
 * @return array<string, string>
 */
function cdsErrors(array $raw): array
{
    $result = (new CdsTransformer)->transform(cdsRawRecord($raw));

    expect($result->succeeded())->toBeFalse();

    return array_column(array_map(static fn (FieldError $error): array => $error->toArray(), $result->errors), 'message', 'field');
}

it('maps the happy path H1699', function (): void {
    $item = transformCds(cdsRaw('H1699'));

    expect($item->externalRef)->toBe('H1699')
        ->and($item->bookingRef)->toBe('B1222')
        ->and($item->statusInSource)->toBe('Hire Complete')
        ->and($item->serviceType)->toBe('Airport Drop-off')
        ->and($item->serviceStartedAt->toIso8601String())->toBe('2026-11-26T12:30:00+00:00')
        ->and($item->serviceTimeTbc)->toBeFalse()
        ->and($item->sourceTimeZone)->toBe('Europe/Paris')
        ->and($item->sourceCity)->toBe('Copenhagen')
        ->and($item->currency)->toBe('EUR')
        ->and($item->amountMinor)->toBe(8500)
        ->and($item->revenueExTaxMinor)->toBe(8500)
        ->and($item->costMinor)->toBe(6700)
        ->and($item->vehicleType)->toBe('Business Sedan')
        ->and($item->chauffeurName)->toBe('Chauffeur One')
        ->and($item->partnerName)->toBe('Drives4You')
        ->and($item->clientReference)->toBeNull()
        ->and($item->client->externalCode)->toBe('DCP')
        ->and($item->client->name)->toBe('DCP Solutions GmbH')
        ->and($item->client->email)->toBeNull()
        ->and(array_map(static fn (LocationData $location): array => [$location->role, $location->isPlaceholder], $item->locations))
        ->toBe([[LocationRole::Pickup, false], [LocationRole::Dropoff, false]])
        ->and($item->pickupAddress())->toBe('Novonesis - Avedøre, 1 Jernholmen, Hvidovre, Denmark, 2650')
        ->and($item->dropoffAddress())->toBe('Copenhagen Airport (CPH), 6 Lufthavnsboulevarden, Kastrup, Denmark, 2770');
});

it('keeps null prices null and lists every stop of H1720, the TbC one as a placeholder', function (): void {
    $item = transformCds(cdsRaw('H1720'));

    expect($item->amountMinor)->toBeNull()
        ->and($item->revenueExTaxMinor)->toBeNull()
        ->and($item->costMinor)->toBeNull()
        ->and($item->clientReference)->toBe('1653')
        ->and(array_map(static fn (LocationData $location): array => [$location->role->value, $location->address, $location->isPlaceholder], $item->locations))
        ->toBe([
            ['pickup', 'Borgergade 11, Copenhagen Municipality, Denmark, 1123', false],
            ['stop', 'Clarion Hotel Copenhagen Airport, Copenhagen Airport (CPH), 20 Ellehammersvej, Kastrup, Denmark, 2770', false],
            ['stop', 'Vilhelm Lauritzen Terminal, 1 Vilhelm Lauritzens Alle, Kastrup, Denmark, 2770', false],
            ['stop', 'TbC', true],
            ['dropoff', 'Borgergade 11, Copenhagen Municipality, Denmark, 1123', false],
        ]);
});

it('converts the other samples', function (string $ref, int $amount, string $utc, string $zone): void {
    $item = transformCds(cdsRaw($ref));

    expect($item->amountMinor)->toBe($amount)
        ->and($item->serviceStartedAt->toIso8601String())->toBe($utc)
        ->and($item->sourceTimeZone)->toBe($zone);
})->with([
    'H1723 Helsinki' => ['H1723', 13500, '2026-12-01T08:05:00+00:00', 'Europe/Kyiv'],
    'H1725 Helsinki airport' => ['H1725', 14500, '2026-12-02T03:45:00+00:00', 'Europe/Kyiv'],
    'H1727 not started (the status is the validator\'s business)' => ['H1727', 90000, '2026-12-07T09:00:00+00:00', 'Europe/Paris'],
]);

it('marks the "AS directed" stop of H1727 as a placeholder and joins its client refs', function (): void {
    $item = transformCds(cdsRaw('H1727'));

    expect($item->locations[1]->isPlaceholder)->toBeTrue()
        ->and($item->clientReference)->toBe('DL16691 (6+3 hours)');
});

it('recognises every placeholder spelling, trimmed and in any case', function (string $address): void {
    $item = transformCds(cdsRaw('H1720', ['hire' => ['stops' => [['stop_no' => 0, 'address' => $address]]]]));

    expect($item->locations[1]->isPlaceholder)->toBeTrue();
})->with(['As Directed', ' tbc ', 'TBA', 'n/A', '', '-', '  ']);

it('orders stops by stop_no, not by their position', function (): void {
    $item = transformCds(cdsRaw('H1720', ['hire' => ['stops' => [
        ['stop_no' => 2, 'address' => 'Third'],
        ['stop_no' => 0, 'address' => 'First'],
        ['stop_no' => 1, 'address' => 'Second'],
    ]]]));

    expect(array_map(static fn (LocationData $location): string => $location->address, array_slice($item->locations, 1, 3)))
        ->toBe(['First', 'Second', 'Third']);
});

it('converts local times across daylight saving to UTC', function (string $local, string $utc): void {
    $item = transformCds(cdsRaw('H1699', ['hire' => ['pickup_at' => $local], 'report_row' => []]));

    expect($item->serviceStartedAt->toIso8601String())->toBe($utc);
})->with([
    'winter, UTC+1' => ['2026-01-10T13:30', '2026-01-10T12:30:00+00:00'],
    'summer, UTC+2' => ['2026-07-10T13:30', '2026-07-10T11:30:00+00:00'],
    'last minute before the spring change' => ['2026-03-29T01:59', '2026-03-29T00:59:00+00:00'],
    'in the spring gap: moved forward' => ['2026-03-29T02:30', '2026-03-29T01:30:00+00:00'],
    'after the spring change' => ['2026-03-29T03:00', '2026-03-29T01:00:00+00:00'],
    'the repeated autumn hour: standard time' => ['2026-10-25T02:30', '2026-10-25T01:30:00+00:00'],
    'after the autumn change' => ['2026-10-25T03:00', '2026-10-25T02:00:00+00:00'],
    'with seconds' => ['2026-01-10T13:30:15', '2026-01-10T12:30:15+00:00'],
]);

it('records a placeholder pickup time but still accepts the record', function (): void {
    expect(transformCds(cdsRaw('H1699', ['hire' => ['pickup_time_tbc' => true]]))->serviceTimeTbc)->toBeTrue();
});

it('takes the amount from the decimal value, without float arithmetic', function (mixed $value, int $minor): void {
    expect(transformCds(cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => $value]]))->amountMinor)->toBe($minor);
})->with([
    [0.1 + 0.2, 30],
    [85.1, 8510],
    [1234.565, 123457],
    [900, 90000],
    ['145.50', 14550],
    [0.0, 0],
]);

it('rejects a report row for another hire', function (): void {
    expect(cdsErrors(cdsRaw('H1699', ['report_row' => ['hireNo' => 'H1700']])))
        ->toHaveKey('report_row.hireNo', 'The report row is for H1700, not H1699.');
});

it('rejects an unknown time zone', function (): void {
    expect(cdsErrors(cdsRaw('H1699', ['hire' => ['pickup_time_zone' => 'Mars Standard Time']])))
        ->toHaveKey('hire.pickup_time_zone', 'Unknown time zone "Mars Standard Time".');
});

it('rejects an impossible or malformed pickup time', function (string $value): void {
    expect(cdsErrors(cdsRaw('H1699', ['hire' => ['pickup_at' => $value]])))->toHaveKey('hire.pickup_at');
})->with(['2026-11-31T10:00', '26/11/2026 13:30', '2026-11-26', '']);

it('rejects missing parts and fields', function (array $raw, string $field): void {
    expect(cdsErrors($raw))->toHaveKey($field);
})->with([
    'no hire' => [['client' => ['client_code' => 'X', 'client_name' => 'X'], 'report_row' => ['hireNo' => 'H1']], 'hire'],
    'no client code' => [fn (): array => cdsRaw('H1699', ['client' => ['client_code' => null]]), 'client.client_code'],
    'no status' => [fn (): array => cdsRaw('H1699', ['hire' => ['hire_status' => '']]), 'hire.hire_status'],
    'text amount' => [fn (): array => cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 'eighty']]), 'report_row.fullRevenueIncTax'],
    'hire of another client' => [fn (): array => cdsRaw('H1699', ['hire' => ['client_code' => 'OTHER']]), 'hire.client_code'],
]);

it('copies no personal data of passengers, bookers or chauffeur phones', function (): void {
    $item = transformCds(cdsRaw('H1720'));

    expect(serialize($item))->not->toContain('Passenger Two')
        ->not->toContain('booker2@example.test')
        ->not->toContain('+4500000102')
        ->not->toContain('+4500000302');
});

it('lists every CDS status for the settings', function (): void {
    expect((new CdsTransformer)->statuses())->toBe(['Hire Complete', 'Client dropped', 'Cancelled - Chargeable', 'No Show', 'Cancelled']);
});
