<?php

declare(strict_types=1);

use App\Actions\Geo\ResolveItemCountries;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\ResolutionMethod;
use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Events\TripScopeChanged;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

const KASTRUP = 'Copenhagen Airport (CPH), 6 Lufthavnsboulevarden, Kastrup, Denmark, 2770';
const NYHAVN = 'Nyhavn 1, København, Danmark, 1051';
const OSLO = 'Grand Hotel, 31 Karl Johans gate, Oslo, Norge, 0159';
const NOWHERE = 'Somewhere Street 1, Faraway';

/**
 * @param  list<string>  $addresses
 */
function hireWithRoute(array $addresses, string $city = 'Copenhagen'): BillableItem
{
    return BillableItem::factory()
        ->forSource(geoReferenceData())
        ->withoutTripScope()
        ->withLocations($addresses)
        ->create(['source_city' => $city]);
}

it('gives a hire the scope its route decides', function (array $route, string $city, TripScope $scope, ?TripScopeMethod $method): void {
    $item = hireWithRoute($route, $city);

    app(ResolveItemCountries::class)->handle([$item->id]);

    $item->refresh();
    expect($item->trip_scope)->toBe($scope)
        ->and($item->trip_scope_method)->toBe($method)
        ->and($item->trip_scope_resolved_at)->not->toBeNull();
})->with([
    'all in Denmark' => [[KASTRUP, 'TbC', NYHAVN], 'Paris', TripScope::Domestic, TripScopeMethod::Locations],
    'Denmark and abroad' => [[KASTRUP, OSLO], 'Copenhagen', TripScope::International, TripScopeMethod::Locations],
    'abroad and unresolved' => [[OSLO, NOWHERE], 'Copenhagen', TripScope::International, TripScopeMethod::Locations],
    'Denmark and unresolved' => [[KASTRUP, NOWHERE], 'Copenhagen', TripScope::Unresolved, null],
    'only placeholders, Danish city' => [['As directed', 'TbC'], 'Copenhagen', TripScope::Domestic, TripScopeMethod::CityFallback],
    'only placeholders, foreign city' => [['As directed', 'TbC'], 'Paris', TripScope::International, TripScopeMethod::CityFallback],
    'nothing resolved, Danish city' => [[NOWHERE, 'As directed'], 'Copenhagen', TripScope::Domestic, TripScopeMethod::CityFallback],
    'only placeholders, unknown city' => [['As directed', 'TbC'], 'Atlantis', TripScope::Unresolved, null],
]);

it('writes each location\'s country and how it was found, leaving placeholders and unknown addresses empty', function (): void {
    $item = hireWithRoute([KASTRUP, 'As directed', NOWHERE]);

    app(ResolveItemCountries::class)->handle([$item->id]);

    $locations = $item->locations()->orderBy('sequence')->get();
    expect($locations->map(fn (ItemLocation $location): array => [$location->country_code, $location->country_method, $location->country_confidence])->all())
        ->toBe([
            ['DK', ResolutionMethod::CountryName, 95],
            [null, null, null],
            [null, null, null],
        ]);
});

it('fires TripScopeChanged only when the scope changes', function (): void {
    $item = hireWithRoute([KASTRUP, OSLO]);
    Event::fake([TripScopeChanged::class]);

    app(ResolveItemCountries::class)->handle([$item->id]);
    app(ResolveItemCountries::class)->handle([$item->id]);

    Event::assertDispatchedTimes(TripScopeChanged::class, 1);
    Event::assertDispatched(TripScopeChanged::class, fn (TripScopeChanged $event): bool => $event->item->is($item)
        && $event->from === TripScope::Unresolved
        && $event->to === TripScope::International);
});

it('stamps an unchanged hire as checked without counting it as updated', function (): void {
    $item = hireWithRoute([KASTRUP, NYHAVN]);
    app(ResolveItemCountries::class)->handle([$item->id]);
    $updatedAt = $item->refresh()->updated_at;
    $this->travel(1)->hours();

    app(ResolveItemCountries::class)->handle([$item->id]);

    $item->refresh();
    expect($item->updated_at?->equalTo($updatedAt))->toBeTrue()
        ->and($item->trip_scope_resolved_at?->greaterThan($updatedAt))->toBeTrue();
});

it('leaves the scope of a hire with a draft alone', function (string $state): void {
    $item = BillableItem::factory()->forSource(geoReferenceData())->{$state}()->withLocations([KASTRUP, OSLO])->create(['trip_scope' => TripScope::Domestic]);

    $summary = app(ResolveItemCountries::class)->handle([$item->id]);

    expect($item->refresh()->trip_scope)->toBe(TripScope::Domestic)
        ->and($summary->skipped)->toBe(1)
        ->and($summary->items)->toBe([]);
})->with(['creatingDraft', 'draftCreated']);

it('resolves many hires with a number of queries that does not grow with them, and no HTTP', function (): void {
    geoReferenceData();
    Http::preventStrayRequests();
    // Excluded hires are resolved but not checked for blockers, so only resolving is counted
    // here; the engine has its own query-count test.
    $ids = collect(range(1, 50))
        ->map(fn (int $index): int => hireWithRoute([KASTRUP, $index % 2 === 0 ? OSLO : NYHAVN, 'Street '.$index.', Faraway'])->id)
        ->all();
    BillableItem::query()->whereIn('id', $ids)->update(['status' => ItemStatus::Excluded, 'excluded_at' => now(), 'exclusion_kind' => ExclusionKind::Manual]);

    DB::enableQueryLog();
    $summary = app(ResolveItemCountries::class)->handle($ids);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($summary->count(TripScope::International))->toBe(25)
        ->and($summary->count(TripScope::Unresolved))->toBe(25)
        ->and($queries)->toBeLessThanOrEqual(16);
});
