<?php

declare(strict_types=1);

use App\Actions\Geo\ResolveItemCountries;
use App\Actions\Geo\SaveCityCountry;
use App\Actions\Geo\SavePlaceAlias;
use App\Actions\Geo\SetAddressCountry;
use App\Actions\Geo\SetPlaceAliasActive;
use App\Enums\AuditEvent;
use App\Enums\CountrySource;
use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Jobs\ReResolveItemsJob;
use App\Livewire\Pages\Settings;
use App\Livewire\Settings\AddressCountries;
use App\Livewire\Settings\Addresses;
use App\Livewire\Settings\CityCountries;
use App\Livewire\Settings\DanishPostcodes;
use App\Livewire\Settings\PlaceAliases;
use App\Livewire\Settings\UnresolvedAddresses;
use App\Models\AddressCountryCache;
use App\Models\BillableItem;
use App\Models\CityCountry;
use App\Models\PlaceAlias;
use App\Models\User;
use App\Support\AddressHash;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

const UNKNOWN_STOP = 'Somewhere Street 1, Faraway';

/**
 * @param  list<string>  $route
 */
function addressHire(array $route, array $attributes = []): BillableItem
{
    return BillableItem::factory()->forSource(geoReferenceData())->withoutTripScope()->withLocations($route)->create($attributes);
}

function lastAddressAudit(): Activity
{
    return Activity::query()->latest('id')->firstOrFail();
}

it('opens the Addresses tab for those who may resolve product blockers, with only the country lists', function (): void {
    $billing = userWithRole(Role::Billing);

    $settings = Livewire::actingAs($billing)->test(Settings::class)
        ->assertSet('tab', 'addresses')
        ->assertSeeLivewire(Addresses::class);

    expect(array_keys($settings->instance()->tabs()))->toBe(['addresses']);

    expect(Livewire::actingAs($billing)->test(Addresses::class)->instance()->sections())
        ->toBe(['countries' => 'Country cache', 'unresolved' => 'Unresolved']);

    Livewire::actingAs($billing)->test(PlaceAliases::class)->assertForbidden();
    Livewire::actingAs($billing)->test(CityCountries::class)->assertForbidden();
    Livewire::actingAs($billing)->test(DanishPostcodes::class)->assertForbidden();
});

it('shows every Addresses section to a settings admin', function (): void {
    expect(Livewire::actingAs(superAdmin())->test(Addresses::class)->instance()->sections())
        ->toHaveKeys(['countries', 'unresolved', 'aliases', 'cities', 'postcodes']);
});

it('is closed to users who may neither manage settings nor resolve product blockers', function (): void {
    Livewire::actingAs(userWithRole(Role::Viewer))->test(Addresses::class)->assertForbidden();
    Livewire::actingAs(userWithRole(Role::Viewer))->test(AddressCountries::class)->assertForbidden();
});

it('lists unresolved addresses with how many hires use them', function (): void {
    addressHire(['Copenhagen Airport, Kastrup, Denmark, 2770', UNKNOWN_STOP]);
    addressHire([UNKNOWN_STOP, 'As directed']);

    Livewire::actingAs(userWithRole(Role::Billing))->test(UnresolvedAddresses::class)
        ->assertSeeInOrder([UNKNOWN_STOP, '2'])
        ->assertDontSee('As directed');
});

it('leaves out the addresses of hires whose draft exists, as their scope no longer changes', function (): void {
    addressHire([UNKNOWN_STOP, 'As directed'], ['status' => ItemStatus::DraftCreated]);

    Livewire::actingAs(userWithRole(Role::Billing))->test(UnresolvedAddresses::class)
        ->assertDontSee(UNKNOWN_STOP);
});

it('refuses to remember a country for a placeholder', function (): void {
    geoReferenceData();

    expect(fn () => app(SetAddressCountry::class)->handle(superAdmin(), 'As directed', 'DK'))->toThrow(ValidationException::class);
});

it('refuses the admin-only address actions to billing', function (Closure $call): void {
    geoReferenceData();

    expect(fn () => $call(userWithRole(Role::Billing)))->toThrow(AuthorizationException::class);
})->with([
    'save an alias' => [fn (User $actor): int => app(SavePlaceAlias::class)->handle($actor, null, 'atlantis', 'GR', null)],
    'switch an alias off' => [fn (User $actor): int => app(SetPlaceAliasActive::class)->handle($actor, PlaceAlias::query()->firstOrFail(), false)],
    'save a city' => [fn (User $actor): int => app(SaveCityCountry::class)->handle($actor, geoReferenceData(), null, 'Atlantis', 'GR')],
]);

it('remembers a chosen country, audits it and re-resolves only the hires using the address', function (): void {
    $billing = userWithRole(Role::Billing);
    $first = addressHire(['Copenhagen Airport, Kastrup, Denmark, 2770', UNKNOWN_STOP]);
    $second = addressHire([UNKNOWN_STOP, 'As directed']);
    addressHire(['Grand Hotel, Oslo, Norge, 0159', 'Elsewhere 2, Nowhere']);
    Queue::fake([ReResolveItemsJob::class]);

    Livewire::actingAs($billing)->test(UnresolvedAddresses::class)
        ->call('openSetCountry', AddressHash::of(UNKNOWN_STOP))
        ->assertSet('countryAddress', UNKNOWN_STOP)
        ->set('countryCode', 'DK')
        ->call('saveCountry')
        ->assertHasNoErrors()
        ->assertSet('showSetCountry', false);

    $row = AddressCountryCache::query()->sole();
    expect($row->country_code)->toBe('DK')
        ->and($row->source)->toBe(CountrySource::Manual)
        ->and($row->resolved_by)->toBe($billing->id)
        ->and(lastAddressAudit()->event)->toBe(AuditEvent::AddressCountrySet->value)
        ->and(lastAddressAudit()->properties->all())->toMatchArray(['address' => 'somewhere street 1, faraway', 'from' => null, 'to' => 'DK']);
    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$first->id, $second->id]);
});

it('gives every hire using an address its scope once its country is chosen', function (): void {
    $first = addressHire(['Copenhagen Airport, Kastrup, Denmark, 2770', UNKNOWN_STOP], ['source_city' => 'Paris']);
    $second = addressHire([UNKNOWN_STOP, 'As directed'], ['source_city' => 'Paris']);

    Livewire::actingAs(userWithRole(Role::Billing))->test(UnresolvedAddresses::class)
        ->call('openSetCountry', AddressHash::of(UNKNOWN_STOP))
        ->set('countryCode', 'DK')
        ->call('saveCountry');

    expect($first->refresh()->trip_scope)->toBe(TripScope::Domestic)
        ->and($second->refresh()->trip_scope)->toBe(TripScope::Domestic)
        ->and($second->trip_scope_method)->toBe(TripScopeMethod::Locations);
});

it('requires a known country', function (): void {
    addressHire([UNKNOWN_STOP, 'As directed']);

    Livewire::actingAs(userWithRole(Role::Billing))->test(UnresolvedAddresses::class)
        ->call('openSetCountry', AddressHash::of(UNKNOWN_STOP))
        ->set('countryCode', 'XX')
        ->call('saveCountry')
        ->assertHasErrors(['country_code' => 'in']);

    expect(AddressCountryCache::query()->count())->toBe(0);
});

it('changes a cached country from the country cache list', function (): void {
    $address = 'Grand Hotel, Oslo, Norge, 0159';
    AddressCountryCache::factory()->create(['address_hash' => AddressHash::of($address), 'normalized_address' => AddressHash::normalize($address), 'country_code' => 'NO']);

    Livewire::actingAs(superAdmin())->test(AddressCountries::class)
        ->assertSee('grand hotel, oslo, norge, 0159')
        ->call('openSetCountry', AddressHash::of($address))
        ->assertSet('countryCode', 'NO')
        ->set('countryCode', 'SE')
        ->call('saveCountry');

    expect(AddressCountryCache::query()->sole()->only(['country_code', 'source']))->toBe(['country_code' => 'SE', 'source' => CountrySource::Manual])
        ->and(lastAddressAudit()->properties['from'])->toBe('NO (rule)');
});

it('adds an alias, audits it and re-resolves only hires whose unresolved address contains it', function (): void {
    $affected = addressHire(['Hotel Faraway, Utopia Road 1, Atlantis', 'As directed']);
    $resolvedByName = addressHire(['Grand Hotel, Oslo, Norge, 0159', 'Atlantis Street 2, Norge']);
    app(ResolveItemCountries::class)->handle([$affected->id, $resolvedByName->id]);
    Queue::fake([ReResolveItemsJob::class]);

    Livewire::actingAs(superAdmin())->test(PlaceAliases::class)
        ->call('create')
        ->set('aliasName', 'Atlantis')
        ->set('aliasCountry', 'GR')
        ->set('aliasNote', 'Test city')
        ->call('save')
        ->assertHasNoErrors();

    expect(PlaceAlias::query()->where('alias_normalized', 'atlantis')->sole()->country_code)->toBe('GR')
        ->and(lastAddressAudit()->event)->toBe(AuditEvent::PlaceAliasChanged->value)
        ->and(lastAddressAudit()->properties['action'])->toBe('created');
    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$affected->id]);
});

it('refuses an alias that exists already, also when switched off', function (): void {
    geoReferenceData();
    PlaceAlias::query()->where('alias_normalized', 'billund')->update(['is_active' => false]);

    Livewire::actingAs(superAdmin())->test(PlaceAliases::class)
        ->call('create')
        ->set('aliasName', 'BILLUND')
        ->set('aliasCountry', 'DK')
        ->call('save')
        ->assertHasErrors(['alias'])
        ->assertSee('This alias exists already (it may be switched off).');
});

it('refuses an alias that differs from an existing one only in punctuation, and one without letters', function (string $name, string $message): void {
    geoReferenceData();
    PlaceAlias::query()->create(['alias_normalized' => 'st. moritz', 'country_code' => 'CH']);

    Livewire::actingAs(superAdmin())->test(PlaceAliases::class)
        ->call('create')
        ->set('aliasName', $name)
        ->set('aliasCountry', 'CH')
        ->call('save')
        ->assertHasErrors(['alias'])
        ->assertSee($message);
})->with([
    ['St Moritz', 'This alias exists already (it may be switched off).'],
    ['--', 'Enter a place name with letters or digits.'],
]);

it('re-resolves hires whose address only matches the alias once æ and ß are folded', function (): void {
    $naestved = addressHire(['Næstved Storcenter, Næstved', 'As directed']);
    $strasse = addressHire(['Hauptstraße 5, Irgendwo', 'As directed']);
    app(ResolveItemCountries::class)->handle([$naestved->id, $strasse->id]);
    Queue::fake([ReResolveItemsJob::class]);

    app(SavePlaceAlias::class)->handle(superAdmin(), null, 'naestved', 'DK', null);
    app(SavePlaceAlias::class)->handle(superAdmin(), null, 'hauptstrasse', 'DE', null);

    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$naestved->id]);
    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$strasse->id]);
});

it('re-resolves a hire found only by a weak country name when an alias is added', function (): void {
    $hire = addressHire(['Hotel Sverige, Somevej 3, Faraway', 'As directed']);
    app(ResolveItemCountries::class)->handle([$hire->id]);
    expect($hire->locations()->orderBy('sequence')->first()?->country_code)->toBe('SE');
    Queue::fake([ReResolveItemsJob::class]);

    app(SavePlaceAlias::class)->handle(superAdmin(), null, 'faraway', 'DK', null);

    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$hire->id]);
});

it('re-resolves the hires an alias placed when it is switched off', function (): void {
    $hire = addressHire(['Hotel Faraway, Utopia Road 1, Atlantis', 'As directed']);
    $alias = PlaceAlias::query()->create(['alias_normalized' => 'atlantis', 'country_code' => 'GR']);
    app(ResolveItemCountries::class)->handle([$hire->id]);
    Queue::fake([ReResolveItemsJob::class]);

    app(SetPlaceAliasActive::class)->handle(superAdmin(), $alias, false);

    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$hire->id]);
});

it('switches an alias off instead of deleting it, and back on', function (): void {
    geoReferenceData();
    $alias = PlaceAlias::query()->where('alias_normalized', 'gatwick')->sole();

    $component = Livewire::actingAs(superAdmin())->test(PlaceAliases::class)
        ->call('setActive', $alias->id, false)
        ->assertSee('Switched off');

    expect($alias->refresh()->is_active)->toBeFalse()
        ->and(lastAddressAudit()->properties['action'])->toBe('deactivated');

    $component->call('setActive', $alias->id, true);

    expect($alias->refresh()->is_active)->toBeTrue()
        ->and(lastAddressAudit()->properties['action'])->toBe('reactivated');
});

it('never switches a seeded alias back on or overwrites an edited one', function (): void {
    geoReferenceData();
    PlaceAlias::query()->where('alias_normalized', 'gatwick')->update(['is_active' => false]);
    PlaceAlias::query()->where('alias_normalized', 'billund')->update(['country_code' => 'SE']);

    (new Database\Seeders\PlaceAliasSeeder)->run();

    expect(PlaceAlias::query()->where('alias_normalized', 'gatwick')->value('is_active'))->toBeFalse()
        ->and(PlaceAlias::query()->where('alias_normalized', 'billund')->value('country_code'))->toBe('SE');
});

it('changes a city\'s country, audits it and re-resolves only that city\'s fallback hires', function (): void {
    $fallback = addressHire(['As directed', 'TbC'], ['source_city' => 'Billund', 'trip_scope_method' => TripScopeMethod::CityFallback, 'trip_scope' => TripScope::Domestic]);
    addressHire(['Copenhagen Airport, Kastrup, Denmark, 2770', 'As directed'], ['source_city' => 'Billund', 'trip_scope' => TripScope::Domestic, 'trip_scope_method' => TripScopeMethod::Locations]);
    addressHire(['As directed', 'TbC'], ['source_city' => 'Aarhus', 'trip_scope_method' => TripScopeMethod::CityFallback, 'trip_scope' => TripScope::Domestic]);
    $city = CityCountry::query()->where('city_normalized', 'billund')->sole();
    Queue::fake([ReResolveItemsJob::class]);

    Livewire::actingAs(superAdmin())->test(CityCountries::class)
        ->call('edit', $city->id)
        ->set('cityCountry', 'SE')
        ->call('save')
        ->assertHasNoErrors();

    expect($city->refresh()->country_code)->toBe('SE')
        ->and(lastAddressAudit()->event)->toBe(AuditEvent::CityCountryChanged->value)
        ->and(lastAddressAudit()->properties->all())->toMatchArray(['city' => 'billund', 'from' => 'billund → DK', 'to' => 'billund → SE']);
    Queue::assertPushed(ReResolveItemsJob::class, fn (ReResolveItemsJob $job): bool => $job->itemIds === [$fallback->id]);
});

it('shows how many postcodes are loaded and when', function (): void {
    geoReferenceData();

    Livewire::actingAs(superAdmin())->test(DanishPostcodes::class)
        ->assertSee('1159')
        ->assertSee('GeoNames');
});
