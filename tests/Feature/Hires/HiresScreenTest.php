<?php

declare(strict_types=1);

use App\Actions\Geo\ResolveItemCountries;
use App\Blockers\BlockerEngine;
use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Enums\TripScope;
use App\Livewire\Hires\HireSheet;
use App\Livewire\Pages\Hires;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Models\MerchantChargeDecision;
use App\Models\SourceClient;
use App\Support\Navigation\MainMenu;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A blocked hire: its client is not linked.
 *
 * @param  array<string, mixed>  $attributes
 */
function blockedHire(array $attributes = []): BillableItem
{
    $item = readyHire($attributes, linked: false);
    app(BlockerEngine::class)->evaluate([$item->id]);

    return $item->refresh();
}

function unplacedHire(): BillableItem
{
    geoReferenceData();
    $item = readyHire();
    $item->update(['trip_scope' => TripScope::Unresolved, 'trip_scope_method' => null]);
    ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 0, 'address' => 'Copenhagen Airport (CPH), Kastrup, Denmark, 2770']);
    ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 1, 'address' => 'Unknown Plaza 7, Nowhereville']);
    app(ResolveItemCountries::class)->handle([$item->id]);

    return $item->refresh();
}

it('lists the blocked hires by default, with counts per status and per blocker', function (): void {
    $blocked = blockedHire(['external_ref' => 'H2001']);
    $alsoBlocked = blockedHire(['external_ref' => 'H2002', 'amount_minor' => null]);
    $queued = readyHire(['external_ref' => 'H2003']);
    app(BlockerEngine::class)->evaluate([$queued->id]);

    $component = Livewire::actingAs(userWithRole(Role::Viewer))->test(Hires::class)
        ->assertSee(['H2001', 'H2002'])
        ->assertDontSee('H2003')
        ->assertSet('status', 'attention');

    expect($component->instance()->statusCounts)->toMatchArray(['all' => 3, 'attention' => 2, 'queued' => 1, 'draft' => 0])
        ->and($component->instance()->blockerCounts)->toMatchArray([BlockerType::CustomerNotLinked->value => 2, BlockerType::AmountInvalid->value => 1]);

    $component->call('setStatus', 'queued')
        ->assertSee('H2003')
        ->assertDontSee('H2001');
});

it('filters by a blocker card, and a second click clears it', function (): void {
    blockedHire(['external_ref' => 'H2001']);
    blockedHire(['external_ref' => 'H2002', 'amount_minor' => null]);

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Hires::class)
        ->call('filterByBlocker', BlockerType::AmountInvalid->value)
        ->assertSet('blockerFilter', 'amount_invalid')
        ->assertSee('H2002')
        ->assertDontSee('H2001')
        ->call('filterByBlocker', BlockerType::AmountInvalid->value)
        ->assertSet('blockerFilter', '')
        ->assertSee(['H2001', 'H2002']);
});

it('searches by hire ref, booking ref and client, and filters by client, scope and pickup date', function (): void {
    $client = SourceClient::factory()->create(['source_id' => blockerWorld()->id, 'name' => 'Nordlys Travel']);
    blockedHire(['external_ref' => 'H2001', 'booking_ref' => 'B-777']);
    blockedHire(['external_ref' => 'H2002', 'source_client_id' => $client->id, 'trip_scope' => TripScope::International, 'service_started_at' => '2026-11-20 10:00:00']);

    $component = Livewire::actingAs(userWithRole(Role::Viewer))->test(Hires::class);

    $component->set('search', 'h2001')->assertSee('H2001')->assertDontSee('H2002');
    $component->set('search', 'B-777')->assertSee('H2001')->assertDontSee('H2002');
    $component->set('search', 'nordlys')->assertSee('H2002')->assertDontSee('H2001');
    $component->set('search', '%')->assertDontSee(['H2001', 'H2002']);
    $component->call('clearFilters')->set('clientFilter', (string) $client->id)->assertSee('H2002')->assertDontSee('H2001');
    $component->call('clearFilters')->set('scopeFilter', 'international')->assertSee('H2002')->assertDontSee('H2001');
    $component->call('clearFilters')->set('pickupFrom', '2026-11-25')->assertSee('H2001')->assertDontSee('H2002');
    $component->call('clearFilters')->set('pickupTo', '2026-11-20')->assertSee('H2002')->assertDontSee('H2001');
});

it('pages by 50 and sorts by amount', function (): void {
    $source = blockerWorld();
    $client = SourceClient::factory()->create(['source_id' => $source->id]);
    BillableItem::factory()->forSource($source)->resolved()->blocked()->count(51)->sequence(fn ($sequence): array => [
        'external_ref' => sprintf('H%04d', 3000 + $sequence->index),
        'amount_minor' => 1000 + $sequence->index,
        'source_client_id' => $client->id,
    ])->create();

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Hires::class)
        ->call('sortBy', 'amount')
        ->assertSee('H3050')
        ->assertDontSee('H3000')
        ->call('sortBy', 'amount')
        ->assertSet('direction', 'asc')
        ->assertSee('H3000')
        ->assertDontSee('H3050');
});

it('counts the blocked hires on the sidebar badge', function (): void {
    blockedHire();
    blockedHire();
    readyHire();
    $this->actingAs(userWithRole(Role::Viewer));

    expect(app(MainMenu::class)->badgeCount('hires'))->toBe(2);
});

it('opens a hire from an upper-case ulid in the url, and ignores an unknown one', function (): void {
    $item = blockedHire(['external_ref' => 'H2001']);

    Livewire::actingAs(userWithRole(Role::Viewer))->withQueryParams(['hire' => strtoupper($item->ulid)])->test(Hires::class)
        ->assertSet('selectedHire', $item->ulid)
        ->assertSet('showSheet', true);

    Livewire::actingAs(userWithRole(Role::Viewer))->withQueryParams(['hire' => '01JUNKUNKNOWNULID0000000000'])->test(Hires::class)
        ->assertSet('selectedHire', '')
        ->assertSet('showSheet', false);
});

it('shows every tab of the sheet', function (string $tab, string $text): void {
    $item = blockedHire(['external_ref' => 'H2001', 'chauffeur_name' => 'Mads Kofoed', 'vehicle_type' => 'Business Sedan']);
    MerchantChargeDecision::factory()->create(['source_id' => $item->source_id, 'external_ref' => 'H2001', 'applies' => true]);

    Livewire::actingAs(superAdmin())->test(HireSheet::class, ['ulid' => $item->ulid])
        ->call('setTab', $tab)
        ->assertOk()
        ->assertSee($text);
})->with([
    'hire' => ['hire', 'Business Sedan'],
    'client' => ['client', 'May pay by payment link'],
    'chauffeur' => ['chauffeur', 'Mads Kofoed'],
    'pricing' => ['pricing', 'Invoiced amount'],
    'preview' => ['preview', 'Client not linked'],
    'history' => ['history', 'Blocker history'],
]);

it('shows the fix only to users holding its permission, and "Needs" to the rest', function (): void {
    $item = unplacedHire();
    expect($item->status)->toBe(ItemStatus::Blocked);

    Livewire::actingAs(userWithRole(Role::Billing))->test(HireSheet::class, ['ulid' => $item->ulid])
        ->assertSee(__('Choose country'))
        ->assertDontSee(__('Needs: :permission', ['permission' => BlockerType::TripScopeUnresolved->permission()->label()]));

    Livewire::actingAs(userWithRole(Role::Viewer))->test(HireSheet::class, ['ulid' => $item->ulid])
        ->assertDontSee(__('Choose country'))
        ->assertSee(__('Needs: :permission', ['permission' => BlockerType::TripScopeUnresolved->permission()->label()]))
        ->call('openCountry', $item->locations->last()->id)
        ->assertForbidden();
});

it('fixes a country from the sheet and tells the list', function (): void {
    $item = unplacedHire();
    $location = $item->locations()->where('sequence', 1)->sole();

    Livewire::actingAs(userWithRole(Role::Billing))->test(HireSheet::class, ['ulid' => $item->ulid])
        ->call('openCountry', $location->id)
        ->assertSet('rememberForAddress', true)
        ->set('countryCode', 'DK')
        ->call('saveCountry')
        ->assertHasNoErrors()
        ->assertSet('showCountry', false)
        ->assertDispatched('hire-updated')
        ->assertSee(__('Queued (drafts paused): drafts are created when someone turns automatic drafts on or uses "Create draft now".'));

    expect($item->refresh()->status)->toBe(ItemStatus::Queued);
});

it('answers the payment link question from the sheet, showing the 1007 line first', function (): void {
    $item = readyHire(['amount_minor' => 10000], ['may_pay_by_link' => true]);
    app(BlockerEngine::class)->evaluate([$item->id]);

    Livewire::actingAs(userWithRole(Role::Billing))->test(HireSheet::class, ['ulid' => $item->ulid])
        ->call('openMerchant')
        ->assertSee('4,00')
        ->call('saveMerchant')
        ->assertHasErrors('merchantAnswer')
        ->set('merchantAnswer', 'yes')
        ->set('merchantLinkSentOn', '2026-12-02')
        ->call('saveMerchant')
        ->assertHasNoErrors()
        ->assertDispatched('hire-updated');

    expect($item->refresh()->status)->toBe(ItemStatus::Queued)
        ->and(MerchantChargeDecision::query()->sole()->applies)->toBeTrue();
});

it('asks before excluding a client from the sheet', function (): void {
    $item = blockedHire();

    $component = Livewire::actingAs(userWithRole(Role::Billing))->test(HireSheet::class, ['ulid' => $item->ulid])
        ->call('setClientFlag', 'is_excluded', true)
        ->assertSet('showExcludeClient', true);

    expect($item->refresh()->status)->toBe(ItemStatus::Blocked);

    $component->call('confirmExcludeClient');

    expect($item->refresh()->status)->toBe(ItemStatus::Excluded);
});

it('excludes the selected hires with a reason, and re-checks them', function (): void {
    $first = blockedHire(['external_ref' => 'H2001']);
    $second = blockedHire(['external_ref' => 'H2002']);

    Livewire::actingAs(userWithRole(Role::Billing))->test(Hires::class)
        ->set('selected', [strtoupper($first->ulid), $second->ulid])
        ->call('recheckSelected')
        ->assertSet('selected', [])
        ->set('selected', [$first->ulid, $second->ulid])
        ->call('openBulkExclude')
        ->call('excludeSelected')
        ->assertHasErrors('bulkExcludeReason')
        ->set('bulkExcludeReason', 'Test hires')
        ->call('excludeSelected')
        ->assertHasNoErrors();

    expect($first->refresh()->status)->toBe(ItemStatus::Excluded)
        ->and($second->refresh()->excluded_reason)->toBe('Test hires');
});

it('refuses bulk exclude without items.exclude', function (): void {
    blockedHire();

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Hires::class)
        ->call('openBulkExclude')
        ->assertForbidden();
});

it('counts in a fixed number of queries for a full page', function (): void {
    $source = blockerWorld();
    $client = SourceClient::factory()->create(['source_id' => $source->id]);
    BillableItem::factory()->forSource($source)->resolved()->blocked()->count(50)->create(['source_client_id' => $client->id]);
    $user = userWithRole(Role::Viewer);

    DB::enableQueryLog();
    Livewire::actingAs($user)->test(Hires::class)->assertOk();

    expect(count(DB::getQueryLog()))->toBeLessThan(30);
});
