<?php

declare(strict_types=1);

use App\Actions\Blockers\OverrideBlocker;
use App\Actions\Blockers\RecordMerchantChargeDecision;
use App\Actions\Clients\UpdateSourceClientFlags;
use App\Actions\Geo\ResolveItemCountries;
use App\Actions\Items\ExcludeItem;
use App\Actions\Items\SetAdhocRecipient;
use App\Actions\Items\SetLocationCountry;
use App\Actions\Items\UnexcludeItem;
use App\Enums\AuditEvent;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\ResolutionMethod;
use App\Enums\Role;
use App\Enums\TripScope;
use App\Jobs\RecheckBlockersJob;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use App\Models\ItemLocation;
use App\Models\MerchantChargeDecision;
use App\Models\SourceClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

const NOWHERE_STOP = 'Unknown Plaza 7, Nowhereville';

/**
 * A ready hire whose only problem is one address no rule can place.
 */
function hireWithUnknownStop(?SourceClient $client = null): BillableItem
{
    geoReferenceData();
    $item = readyHire($client instanceof SourceClient ? ['source_client_id' => $client->id] : []);
    $item->update(['trip_scope' => TripScope::Unresolved, 'trip_scope_method' => null]);
    ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 0, 'address' => 'Copenhagen Airport (CPH), Kastrup, Denmark, 2770']);
    ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 1, 'address' => NOWHERE_STOP]);
    app(ResolveItemCountries::class)->handle([$item->id]);

    return $item->refresh();
}

function lastFixAudit(): Activity
{
    return Activity::query()->latest('id')->firstOrFail();
}

it('fixes a country once and unblocks every hire using the address', function (): void {
    $first = hireWithUnknownStop();
    $second = hireWithUnknownStop();
    expect($first->status)->toBe(ItemStatus::Blocked)->and($second->status)->toBe(ItemStatus::Blocked);
    $location = $first->locations()->where('address', NOWHERE_STOP)->sole();

    app(SetLocationCountry::class)->handle(userWithRole(Role::Billing), $location, 'DK', rememberForAddress: true);

    expect($first->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($first->trip_scope)->toBe(TripScope::Domestic)
        ->and($second->refresh()->status)->toBe(ItemStatus::Queued);
});

it('pins a country on one hire only, and resolving never overwrites it until the route changes', function (): void {
    $item = hireWithUnknownStop();
    $other = hireWithUnknownStop();
    $location = $item->locations()->where('address', NOWHERE_STOP)->sole();

    app(SetLocationCountry::class)->handle(userWithRole(Role::Billing), $location, 'SE', rememberForAddress: false);
    app(ResolveItemCountries::class)->handle([$item->id, $other->id]);

    expect($location->refresh()->country_code)->toBe('SE')
        ->and($location->country_method)->toBe(ResolutionMethod::Manual)
        ->and($location->country_pinned)->toBeTrue()
        ->and($item->refresh()->trip_scope)->toBe(TripScope::International)
        ->and($item->status)->toBe(ItemStatus::Queued)
        ->and($other->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and(lastFixAudit()->event)->toBe(AuditEvent::LocationCountrySet->value);
});

it('drops a pinned country when the source sends a different route', function (): void {
    // The customer lookups ingest queues are tested in Customers\FindCustomerCandidatesTest.
    Queue::fake([App\Jobs\FindCustomerCandidatesJob::class, App\Jobs\EnsureAdhocMappingJob::class]);
    $source = geoReferenceData();
    blockerWorld();
    $raw = cdsRaw('H1699', ['hire' => ['dropoff_address' => NOWHERE_STOP]]);
    $ingest = fn (array $raw) => app(App\Ingestion\IngestPipeline::class)->receive($source, App\Models\User::factory()->create(), new App\Ingestion\Data\RunData((string) Illuminate\Support\Str::uuid(), 1, 1), [['external_ref' => 'H1699', 'raw' => $raw]]);
    $ingest($raw);
    $item = BillableItem::query()->where('external_ref', 'H1699')->sole();
    $location = $item->locations()->where('address', NOWHERE_STOP)->sole();
    app(SetLocationCountry::class)->handle(superAdmin(), $location, 'SE', rememberForAddress: false);

    $ingest(cdsRaw('H1699', ['hire' => ['dropoff_address' => NOWHERE_STOP.' 2']]));

    $replaced = $item->locations()->orderByDesc('sequence')->first();
    expect($replaced?->country_pinned)->toBeFalse()
        ->and($replaced?->country_code)->toBeNull();
});

it('answers a payment link once and unblocks the hire; before import the answer waits for it', function (): void {
    $item = readyHire([], ['may_pay_by_link' => true]);
    app(App\Blockers\BlockerEngine::class)->evaluate([$item->id]);
    expect($item->refresh()->status)->toBe(ItemStatus::Blocked);

    app(RecordMerchantChargeDecision::class)->handle(userWithRole(Role::Billing), $item->source, $item->external_ref, true, '2026-12-02', 'Link sent by email');

    $decision = MerchantChargeDecision::query()->sole();
    expect($item->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($decision->billable_item_id)->toBe($item->id)
        ->and($decision->rate_bps)->toBe(400)
        ->and(lastFixAudit()->properties->all())->toMatchArray(['hire' => $item->external_ref, 'from' => null, 'to' => 'yes', 'note' => 'Link sent by email']);
});

it('records a decision before the hire is imported, and the hire arrives answered', function (): void {
    // The customer lookups ingest queues are tested in Customers\FindCustomerCandidatesTest.
    Queue::fake([App\Jobs\FindCustomerCandidatesJob::class, App\Jobs\EnsureAdhocMappingJob::class]);
    $source = blockerWorld();
    geoReferenceData();
    app(RecordMerchantChargeDecision::class)->handle(superAdmin(), $source, 'h1699', false, null, null);
    $client = SourceClient::factory()->create(['source_id' => $source->id, 'external_code' => 'DCP', 'may_pay_by_link' => true]);

    app(App\Ingestion\IngestPipeline::class)->receive($source, App\Models\User::factory()->create(), new App\Ingestion\Data\RunData((string) Illuminate\Support\Str::uuid(), 1, 1), [['external_ref' => 'H1699', 'raw' => cdsRaw('H1699')]]);

    $item = BillableItem::query()->where('external_ref', 'H1699')->sole();
    expect(MerchantChargeDecision::query()->sole()->billable_item_id)->toBe($item->id)
        ->and($item->sourceClient->is($client))->toBeTrue()
        ->and(ItemBlocker::query()->where('billable_item_id', $item->id)->where('type', BlockerType::MerchantChargeUnanswered)->exists())->toBeFalse();
});

it('changes a decision with its history, but not while the draft is built or after', function (string $status): void {
    $item = readyHire([], ['may_pay_by_link' => true]);
    app(RecordMerchantChargeDecision::class)->handle(superAdmin(), $item->source, $item->external_ref, true, null, null);
    app(RecordMerchantChargeDecision::class)->handle(superAdmin(), $item->source, $item->external_ref, false, null, 'Paid by card after all');
    expect(lastFixAudit()->properties->all())->toMatchArray(['from' => 'yes', 'to' => 'no', 'note' => 'Paid by card after all']);
    BillableItem::query()->whereKey($item->id)->update(['status' => $status]);

    expect(fn () => app(RecordMerchantChargeDecision::class)->handle(superAdmin(), $item->source, $item->external_ref, true, null, null))->toThrow(ValidationException::class)
        ->and(MerchantChargeDecision::query()->sole()->applies)->toBeFalse();
})->with([ItemStatus::CreatingDraft->value, ItemStatus::DraftCreated->value]);

it('re-checks every open hire of a client when a flag changes', function (): void {
    $onScreen = readyHire([], ['may_pay_by_link' => false]);
    $sibling = readyHire(['source_client_id' => $onScreen->source_client_id]);
    app(App\Blockers\BlockerEngine::class)->evaluate([$onScreen->id, $sibling->id]);
    Queue::fake([RecheckBlockersJob::class]);

    app(UpdateSourceClientFlags::class)->handle(userWithRole(Role::Billing), $onScreen->sourceClient, ['may_pay_by_link' => true], $onScreen);

    expect($onScreen->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and(lastFixAudit()->event)->toBe(AuditEvent::ClientFlagsChanged->value);
    Queue::assertPushed(RecheckBlockersJob::class, fn (RecheckBlockersJob $job): bool => $job->clientId === $onScreen->source_client_id);
});

it('excludes a client\'s open hires and includes only those again, never one a person excluded', function (): void {
    $open = readyHire();
    $client = $open->sourceClient;
    $byPerson = readyHire(['source_client_id' => $client->id]);
    app(ExcludeItem::class)->handle(superAdmin(), $byPerson, 'client excluded');

    app(UpdateSourceClientFlags::class)->handle(superAdmin(), $client, ['is_excluded' => true]);
    expect($open->refresh()->status)->toBe(ItemStatus::Excluded)
        ->and($open->exclusion_kind)->toBe(ExclusionKind::ClientExcluded);

    app(UpdateSourceClientFlags::class)->handle(superAdmin(), $client, ['is_excluded' => false]);

    expect($open->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($open->excluded_at)->toBeNull()
        ->and($byPerson->refresh()->status)->toBe(ItemStatus::Excluded)
        ->and($byPerson->exclusion_kind)->toBe(ExclusionKind::Manual);
});

it('includes a hire again only when a person excluded it', function (): void {
    $item = readyHire(['amount_minor' => null]);
    app(ExcludeItem::class)->handle(userWithRole(Role::Billing), $item, 'Test booking');
    expect($item->refresh()->status)->toBe(ItemStatus::Excluded);

    app(UnexcludeItem::class)->handle(userWithRole(Role::Billing), $item);
    expect($item->refresh()->status)->toBe(ItemStatus::Blocked);

    $byClient = readyHire(['status' => ItemStatus::Excluded, 'excluded_at' => now(), 'excluded_reason' => 'client excluded', 'exclusion_kind' => ExclusionKind::ClientExcluded]);
    expect(fn () => app(UnexcludeItem::class)->handle(superAdmin(), $byClient))->toThrow(ValidationException::class);
});

it('requires a reason to exclude', function (): void {
    expect(fn () => app(ExcludeItem::class)->handle(superAdmin(), readyHire(), '  '))->toThrow(ValidationException::class);
});

it('clears the ad hoc blocker once the recipient is named', function (): void {
    $item = readyHire([], ['is_adhoc' => true]);
    app(App\Blockers\BlockerEngine::class)->evaluate([$item->id]);

    app(SetAdhocRecipient::class)->handle(userWithRole(Role::Billing), $item, 'Jane Doe', new App\Services\Invoicing\Data\PostalAddress);

    expect($item->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($item->recipient_name)->toBe('Jane Doe');
});

it('lets only a super admin override a raised blocker, with a note', function (): void {
    $item = readyHire();
    $raised = ItemBlocker::factory()->ofType(BlockerType::PossibleDuplicateInvoice, 'item.external_ref')->raised()->create(['billable_item_id' => $item->id]);
    app(App\Blockers\BlockerEngine::class)->evaluate([$item->id]);

    expect(fn () => app(OverrideBlocker::class)->handle(userWithRole(Role::Billing), $raised, 'Not a duplicate'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(OverrideBlocker::class)->handle(superAdmin(), $raised, ''))->toThrow(ValidationException::class);

    app(OverrideBlocker::class)->handle(superAdmin(), $raised, 'Checked in e-conomic: not a duplicate');

    expect($raised->refresh()->resolution)->toBe(BlockerResolution::Overridden)
        ->and($raised->resolution_note)->toBe('Checked in e-conomic: not a duplicate')
        ->and($item->refresh()->status)->toBe(ItemStatus::Queued);
});

it('refuses each fix without its permission', function (Closure $fix): void {
    expect(fn () => $fix(userWithRole(Role::Viewer), readyHire()))->toThrow(AuthorizationException::class);
})->with([
    'exclude' => [fn ($user, BillableItem $item) => app(ExcludeItem::class)->handle($user, $item, 'x')],
    'recipient' => [fn ($user, BillableItem $item) => app(SetAdhocRecipient::class)->handle($user, $item, 'Jane', new App\Services\Invoicing\Data\PostalAddress)],
    'payment link' => [fn ($user, BillableItem $item) => app(RecordMerchantChargeDecision::class)->handle($user, $item->source, $item->external_ref, true, null, null)],
    'client flags' => [fn ($user, BillableItem $item) => app(UpdateSourceClientFlags::class)->handle($user, $item->sourceClient, ['may_pay_by_link' => true])],
]);

it('excludes a client only with items.exclude as well as customers.link', function (): void {
    $item = readyHire();
    $linkOnly = userWithRole(Role::Viewer);
    $linkOnly->givePermissionTo(App\Enums\Permission::CustomersLink->value);

    expect(fn () => app(UpdateSourceClientFlags::class)->handle($linkOnly, $item->sourceClient, ['is_excluded' => true]))->toThrow(AuthorizationException::class);
    app(UpdateSourceClientFlags::class)->handle($linkOnly, $item->sourceClient, ['may_pay_by_link' => true]);

    expect($item->refresh()->status)->not->toBe(ItemStatus::Excluded)
        ->and($item->sourceClient->refresh()->may_pay_by_link)->toBeTrue();
});

it('names the hires it excludes in the client\'s audit entry', function (): void {
    $item = readyHire(['external_ref' => 'H1699']);

    app(UpdateSourceClientFlags::class)->handle(userWithRole(Role::Billing), $item->sourceClient, ['is_excluded' => true]);

    expect(lastFixAudit()->properties?->get('hires'))->toBe(['H1699']);
});

it('takes the address\'s country when one pinned on the hire is remembered for the address after all', function (): void {
    $item = hireWithUnknownStop();
    $location = $item->locations()->where('address', NOWHERE_STOP)->sole();
    app(SetLocationCountry::class)->handle(userWithRole(Role::Billing), $location, 'SE', rememberForAddress: false);

    app(SetLocationCountry::class)->handle(userWithRole(Role::Billing), $location->refresh(), 'DK', rememberForAddress: true);

    expect($location->refresh())
        ->country_code->toBe('DK')
        ->country_pinned->toBeFalse()
        ->and($item->refresh()->trip_scope)->toBe(TripScope::Domestic);
});

it('refuses a recipient for a hire whose client is not ad hoc', function (): void {
    $item = readyHire();

    expect(fn () => app(SetAdhocRecipient::class)->handle(userWithRole(Role::Billing), $item, 'Jane Doe', new App\Services\Invoicing\Data\PostalAddress))->toThrow(ValidationException::class);
});
