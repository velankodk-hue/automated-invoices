<?php

declare(strict_types=1);

use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Jobs\ResolveItemCountriesJob;
use App\Models\BillableItem;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * One CDS record through the ingest pipeline; the test queue is synchronous unless faked.
 *
 * @param  array<string, mixed>  $raw
 */
function ingestOne(Source $source, array $raw): BillableItem
{
    app(IngestPipeline::class)->receive($source, User::factory()->create(), new RunData((string) Str::uuid(), 1, 1), [
        ['external_ref' => $raw['hire']['hire_ref'], 'raw' => $raw],
    ]);

    return BillableItem::query()->where('external_ref', $raw['hire']['hire_ref'])->sole();
}

it('queues country resolution for a hire that arrives', function (): void {
    $source = geoReferenceData();
    Queue::fake([ResolveItemCountriesJob::class]);

    $item = ingestOne($source, cdsRaw('H1699'));

    Queue::assertPushed(ResolveItemCountriesJob::class, fn (ResolveItemCountriesJob $job): bool => $job->itemId === $item->id);
});

it('resolves a hire after ingest when the queue runs', function (): void {
    $item = ingestOne(geoReferenceData(), cdsRaw('H1699'));

    expect($item->trip_scope)->toBe(TripScope::Domestic)
        ->and($item->trip_scope_resolved_at)->not->toBeNull();
});

it('clears the scope when the route changes and queues it to be resolved again', function (): void {
    $source = geoReferenceData();
    ingestOne($source, cdsRaw('H1699'));
    Queue::fake([ResolveItemCountriesJob::class]);

    $item = ingestOne($source, cdsRaw('H1699', ['hire' => ['pickup_address' => 'Grand Hotel, Oslo, Norge, 0159']]));

    expect($item->trip_scope)->toBe(TripScope::Unresolved)
        ->and($item->trip_scope_method)->toBeNull()
        ->and($item->trip_scope_resolved_at)->toBeNull();
    Queue::assertPushed(ResolveItemCountriesJob::class, fn (ResolveItemCountriesJob $job): bool => $job->itemId === $item->id);
});

it('resolves a hire again when only its city changes', function (): void {
    $source = geoReferenceData();
    ingestOne($source, cdsRaw('H1699'));
    Queue::fake([ResolveItemCountriesJob::class]);

    $item = ingestOne($source, cdsRaw('H1699', ['hire' => ['city' => 'Paris']]));

    expect($item->source_city)->toBe('Paris');
    Queue::assertPushed(ResolveItemCountriesJob::class, fn (ResolveItemCountriesJob $job): bool => $job->itemId === $item->id);
});

it('replays the fixture hires and reports each one\'s scope', function (): void {
    geoReferenceData();

    $this->artisan('ingest:replay', ['file' => __DIR__.'/../../Fixtures/cds/records.json'])->assertSuccessful();
    $this->artisan('geo:resolve', ['--all' => true])
        ->expectsOutputToContain('H1723')
        ->expectsOutputToContain('Unresolved')
        ->assertSuccessful();

    expect(BillableItem::query()->orderBy('external_ref')->get()->mapWithKeys(fn (BillableItem $item): array => [
        $item->external_ref => [$item->trip_scope, $item->trip_scope_method],
    ])->all())->toBe([
        'H1699' => [TripScope::Domestic, TripScopeMethod::Locations],
        'H1720' => [TripScope::Domestic, TripScopeMethod::Locations],
        'H1723' => [TripScope::International, TripScopeMethod::Locations],
        'H1725' => [TripScope::International, TripScopeMethod::Locations],
    ]);
});

it('resolves only stale hires by default', function (): void {
    $source = geoReferenceData();
    $stale = BillableItem::factory()->forSource($source)->withoutTripScope()->withLocations(['Grand Hotel, Oslo, Norge, 0159', 'As directed'])->create();
    $current = BillableItem::factory()->forSource($source)->withLocations(['Grand Hotel, Oslo, Norge, 0159', 'As directed'])
        ->create(['trip_scope' => TripScope::Domestic, 'trip_scope_method' => TripScopeMethod::Locations, 'trip_scope_resolved_at' => now()]);

    $this->artisan('geo:resolve')->assertSuccessful();

    expect($stale->refresh()->trip_scope)->toBe(TripScope::International)
        ->and($current->refresh()->trip_scope)->toBe(TripScope::Domestic);
});

it('lists the addresses no rule could place', function (): void {
    $source = geoReferenceData();
    BillableItem::factory()->forSource($source)->withoutTripScope()->withLocations(['Copenhagen Airport, Kastrup, Denmark, 2770', 'Somewhere Street 1, Faraway'])->create();

    $this->artisan('geo:resolve')
        ->expectsOutputToContain('Somewhere Street 1, Faraway')
        ->assertSuccessful();
});

it('refuses an unknown source', function (): void {
    $this->artisan('geo:resolve', ['--source' => 'nope'])
        ->expectsOutputToContain('Unknown source "nope"')
        ->assertFailed();
});
