<?php

declare(strict_types=1);

use App\Enums\ItemStatus;
use App\Enums\MatchMethod;
use App\Enums\Role;
use App\Jobs\FindCustomerCandidatesJob;
use App\Livewire\Clients\ClientSheet;
use App\Livewire\Clients\CustomerLinker;
use App\Livewire\Hires\HireSheet;
use App\Livewire\Pages\Clients;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->source = blockerWorld();
    $this->agreement = EconomicAgreement::query()->sole();
});

/**
 * @param  list<array{number: int, name: string, email?: string|null, barred?: bool, exact?: bool}>  $candidates
 */
function clientWithCandidates(string $code, array $candidates, array $attributes = []): SourceClient
{
    return SourceClient::factory()->create([
        'source_id' => test()->source->id,
        'external_code' => $code,
        'customer_candidates' => array_map(fn (array $candidate): array => ['email' => null, 'barred' => false, 'matched_on' => ['name'], 'exact' => false, ...$candidate], $candidates),
        'candidates_checked_at' => now(),
        ...$attributes,
    ]);
}

it('is for people who link clients', function (): void {
    $this->actingAs(userWithRole(Role::Viewer))->get(route('clients'))->assertForbidden();
    $this->actingAs(userWithRole(Role::Billing))->get(route('clients'))->assertOk()->assertSee(__('Go-live matching'));
});

it('sorts clients into linked, unlinked and excluded tabs with counts, and searches them', function (): void {
    $linked = SourceClient::factory()->create(['source_id' => $this->source->id, 'name' => 'Linked Co']);
    CustomerMapping::factory()->create(['source_client_id' => $linked->id, 'economic_agreement_id' => $this->agreement->id, 'economic_customer_number' => 112, 'economic_customer_name' => 'Linked Customer']);
    SourceClient::factory()->create(['source_id' => $this->source->id, 'name' => 'Unlinked Co']);
    SourceClient::factory()->excluded()->create(['source_id' => $this->source->id, 'name' => 'Excluded Co']);

    $page = Livewire::actingAs(superAdmin())->test(Clients::class)
        ->assertSet('counts', ['linked' => 1, 'unlinked' => 1, 'excluded' => 1])
        ->assertSee('Unlinked Co')->assertDontSee('Linked Co ')->assertDontSee('Excluded Co');

    $page->call('setTab', 'linked')->assertSee('Linked Customer')->assertSee(MatchMethod::AdminSelected->label())->assertDontSee('Unlinked Co');
    $page->call('setTab', 'excluded')->assertSee('Excluded Co');
    $page->call('setTab', 'unlinked')->set('search', 'nothing like it')->assertDontSee('Unlinked Co');
});

it('links only exact, unbarred, single matches with "Link all exact matches", after asking e-conomic again', function (): void {
    $exact = clientWithCandidates('EXACT', [['number' => 112, 'name' => 'A', 'exact' => true], ['number' => 113, 'name' => 'B']], ['name' => 'Exact Co', 'email' => 'Billing@Exact.dk']);
    $nameOnly = clientWithCandidates('NAME', [['number' => 114, 'name' => 'C']]);
    $barred = clientWithCandidates('BARRED', [['number' => 115, 'name' => 'D', 'exact' => true, 'barred' => true]]);
    $twoExact = clientWithCandidates('TWO', [['number' => 116, 'name' => 'E', 'exact' => true], ['number' => 117, 'name' => 'F', 'exact' => true]]);
    // Stored as exact, but customer 118 is another company today (another agreement, or renamed).
    $stale = clientWithCandidates('STALE', [['number' => 118, 'name' => 'Stale Co', 'exact' => true]], ['name' => 'Stale Co', 'email' => 'a@stale.dk']);
    Http::fake([
        'restapi.e-conomic.com/customers/112' => Http::response(economicCustomer(112, ' exact co', 'billing@exact.dk')),
        'restapi.e-conomic.com/customers/118' => Http::response(economicCustomer(118, 'Someone Else', 'x@else.dk')),
    ]);

    Livewire::actingAs(superAdmin())->test(Clients::class)
        ->call('setTab', 'go-live')
        ->call('linkAllExact')
        ->assertDispatched('toast', message: trans_choice(':count exact match is being linked. Each is checked with e-conomic first.|:count exact matches are being linked. Each is checked with e-conomic first.', 2, ['count' => 2]));

    expect($exact->activeMapping()->sole())->economic_customer_number->toBe(112)->match_method->toBe(MatchMethod::AutoExact)
        ->and(CustomerMapping::query()->whereIn('source_client_id', [$nameOnly->id, $barred->id, $twoExact->id, $stale->id])->exists())->toBeFalse();
});

it('shows a refused link as a message', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/114' => Http::response(economicCustomer(114, 'Chosen', barred: true))]);
    $client = clientWithCandidates('NAME', [['number' => 114, 'name' => 'Chosen']]);

    Livewire::actingAs(superAdmin())->test(Clients::class)
        ->call('linkCandidate', $client->id, 114)
        ->assertDispatched('toast', message: 'Customer 114 is barred in e-conomic.', tone: 'danger');
});

it('links one client to a candidate from go-live matching', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/114' => Http::response(economicCustomer(114, 'Chosen'))]);
    $client = clientWithCandidates('NAME', [['number' => 114, 'name' => 'Chosen']]);

    Livewire::actingAs(superAdmin())->test(Clients::class)
        ->call('setTab', 'go-live')
        ->assertSee('Chosen')
        ->call('linkCandidate', $client->id, 114);

    expect($client->activeMapping()->sole()->match_method)->toBe(MatchMethod::AdminSelected);
});

it('queues a lookup for every unlinked client and shows the progress', function (): void {
    Queue::fake([FindCustomerCandidatesJob::class]);
    SourceClient::factory()->count(2)->create(['source_id' => $this->source->id]);
    SourceClient::factory()->adhoc()->create(['source_id' => $this->source->id]);

    Livewire::actingAs(superAdmin())->test(Clients::class)
        ->call('setTab', 'go-live')
        ->call('findAllCandidates')
        ->assertSee(__('Lookups done: :done of :total', ['done' => 0, 'total' => 2]));

    Queue::assertPushed(FindCustomerCandidatesJob::class, 2);
});

it('shows the client sheet with its mapping history and unlinks with a reason', function (): void {
    $hire = readyHire();
    $client = $hire->sourceClient;
    $mapping = $client->activeMapping()->sole();

    Livewire::actingAs(superAdmin())->test(ClientSheet::class, ['clientId' => $client->id])
        ->assertSee($mapping->economic_customer_name)
        ->assertSee($hire->external_ref)
        ->call('openUnlink')
        ->set('unlinkReason', 'Wrong customer')
        ->call('unlink')
        ->assertHasNoErrors()
        ->assertSee(__('Not linked'))
        ->assertSee('Wrong customer');

    expect($mapping->refresh()->invalidated_at)->not->toBeNull();
});

it('links from the hire sheet\'s customer blocker, and the hire reaches 0 blockers', function (): void {
    Http::fake([
        'restapi.e-conomic.com/customers?*' => Http::response(['collection' => [economicCustomer(112)]]),
        'restapi.e-conomic.com/customers/112' => Http::response(economicCustomer(112)),
    ]);
    $hire = readyHire(linked: false);
    app(App\Blockers\BlockerEngine::class)->evaluate([$hire->id]);
    $admin = superAdmin();

    Livewire::actingAs($admin)->test(HireSheet::class, ['ulid' => $hire->ulid])
        ->assertSee(__('Link customer'))
        ->assertSee(__('Create customer'));

    Livewire::actingAs($admin)->test(CustomerLinker::class)
        ->call('openLink', $hire->source_client_id)
        ->set('search', 'Flux')
        ->call('searchCustomers')
        ->assertSee('Flux Tours')
        ->call('link', 112)
        ->assertDispatched('client-linked', clientId: $hire->source_client_id);

    expect($hire->refresh()->status)->toBe(ItemStatus::Queued);
});

it('hides the Link fix from people who cannot link', function (): void {
    $hire = readyHire(linked: false);
    app(App\Blockers\BlockerEngine::class)->evaluate([$hire->id]);

    Livewire::actingAs(userWithRole(Role::Viewer))->test(HireSheet::class, ['ulid' => $hire->ulid])
        ->assertDontSee(__('Link customer'))
        ->assertSee(__('Needs: :permission', ['permission' => App\Enums\Permission::CustomersLink->label()]));

    Livewire::actingAs(userWithRole(Role::Viewer))->test(CustomerLinker::class)
        ->call('openLink', $hire->source_client_id)
        ->assertForbidden();
});
