<?php

declare(strict_types=1);

use App\Blockers\BlockerEngine;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Events\ItemBlocked;
use App\Events\ItemQueued;
use App\Events\ItemUnblocked;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Jobs\RecheckBlockersJob;
use App\Jobs\ResolveItemCountriesJob;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function engine(): BlockerEngine
{
    return app(BlockerEngine::class);
}

/**
 * @return list<string> "type@field" of the item's open blockers
 */
function openBlockerKeys(BillableItem $item): array
{
    return ItemBlocker::query()->where('billable_item_id', $item->id)->whereNull('resolved_at')->orderBy('id')->get()
        ->map(static fn (ItemBlocker $blocker): string => $blocker->type->value.'@'.$blocker->field)->values()->all();
}

it('queues a hire without blockers and blocks one with them', function (): void {
    $clear = readyHire();
    $blocked = readyHire(['amount_minor' => null]);

    $summary = engine()->evaluate([$clear->id, $blocked->id]);

    expect($clear->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($clear->open_blocker_count)->toBe(0)
        ->and($blocked->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and($blocked->open_blocker_count)->toBe(1)
        ->and(openBlockerKeys($blocked))->toBe(['amount_invalid@pricing.full_revenue_inc_tax'])
        ->and([$summary->checked, $summary->queued, $summary->blocked])->toBe([2, 1, 1]);
});

it('inserts new blockers, keeps and refreshes present ones, and auto-clears gone ones', function (): void {
    $item = readyHire(['amount_minor' => null, 'currency' => 'GBP']);
    engine()->evaluate([$item->id]);
    $kept = ItemBlocker::query()->where('billable_item_id', $item->id)->where('type', BlockerType::CurrencyNotEnabled)->sole();

    $item->update(['amount_minor' => 10_000, 'currency' => 'SEK', 'status_in_source' => 'No Show']);
    engine()->evaluate([$item->id]);

    $cleared = ItemBlocker::query()->where('billable_item_id', $item->id)->where('type', BlockerType::AmountInvalid)->sole();
    expect(openBlockerKeys($item))->toBe(['currency_not_enabled@pricing.currency', 'status_not_importable@item.status_in_source'])
        ->and($kept->refresh()->resolved_at)->toBeNull()
        ->and($kept->message_params)->toBe(['currency' => 'SEK'])
        ->and($cleared->resolution)->toBe(BlockerResolution::AutoCleared)
        ->and($cleared->resolved_at)->not->toBeNull()
        ->and($item->refresh()->open_blocker_count)->toBe(2);
});

it('leaves a raised blocker alone but counts it', function (): void {
    $item = readyHire();
    $raised = ItemBlocker::factory()->ofType(BlockerType::PossibleDuplicateInvoice, 'item.external_ref')->raised()->create(['billable_item_id' => $item->id]);

    engine()->evaluate([$item->id]);

    expect($raised->refresh()->resolved_at)->toBeNull()
        ->and($item->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and($item->open_blocker_count)->toBe(1);
});

it('moves a queued hire whose data changed back to blocked', function (): void {
    $item = readyHire();
    engine()->evaluate([$item->id]);
    $item->update(['amount_minor' => 0]);

    engine()->evaluate([$item->id]);

    expect($item->refresh()->status)->toBe(ItemStatus::Blocked);
});

it('never moves a failed hire to queued on an automatic check, only on a person\'s fix', function (): void {
    $item = readyHire(['status' => ItemStatus::Failed]);
    Queue::fake();

    (fn () => RecheckBlockersJob::all()->handle(engine()))();
    expect($item->refresh()->status)->toBe(ItemStatus::Failed);

    engine()->evaluate([$item->id], allowRequeue: true);
    expect($item->refresh()->status)->toBe(ItemStatus::Queued);
});

it('keeps a failed hire for a person to retry when a passing blocker comes and goes', function (): void {
    $item = readyHire(['status' => ItemStatus::Failed, 'retry_required_at' => now()]);
    $agreement = App\Models\EconomicAgreement::query()->sole();

    $agreement->update(['status' => App\Enums\AgreementStatus::Invalid]);
    engine()->evaluate([$item->id]);
    expect($item->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and($item->retry_required_at)->not->toBeNull();

    Event::fake([ItemQueued::class, ItemUnblocked::class]);
    $agreement->update(['status' => App\Enums\AgreementStatus::Connected]);
    engine()->evaluate([$item->id]);

    expect($item->refresh()->status)->toBe(ItemStatus::Failed)
        ->and($item->open_blocker_count)->toBe(0);
    Event::assertNotDispatched(ItemQueued::class);
    Event::assertDispatched(ItemUnblocked::class);

    engine()->evaluate([$item->id], allowRequeue: true);
    expect($item->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($item->retry_required_at)->toBeNull();
});

it('keeps a failed hire failed through excluding and including its client again', function (): void {
    $item = readyHire(['status' => ItemStatus::Failed, 'retry_required_at' => now()]);
    $flags = app(App\Actions\Clients\UpdateSourceClientFlags::class);
    $billing = userWithRole(App\Enums\Role::Billing);

    $flags->handle($billing, $item->sourceClient, ['is_excluded' => true]);
    expect($item->refresh()->status)->toBe(ItemStatus::Excluded);

    $flags->handle($billing, $item->sourceClient->refresh(), ['is_excluded' => false]);
    (fn () => RecheckBlockersJob::forClient($item->source_client_id)->handle(engine()))();

    expect($item->refresh()->status)->toBe(ItemStatus::Failed);
});

it('skips a hire the source changed after the rules ran; its resolve checks it again', function (): void {
    $item = readyHire(['amount_minor' => null]);
    $hook = true;
    DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use ($item, &$hook): void {
        if ($hook && str_contains($query->sql, 'from `merchant_charge_decisions`')) {
            $hook = false;
            DB::table('billable_items')->where('id', $item->id)->update(['data_hash' => str_repeat('f', 64), 'trip_scope_resolved_at' => null]);
        }
    });

    $summary = engine()->evaluate([$item->id]);

    expect($summary->skipped)->toBe(1)
        ->and($item->refresh()->status)->toBe(ItemStatus::Received)
        ->and(ItemBlocker::query()->count())->toBe(0);
});

it('blocks a failed hire that now has violations', function (): void {
    $item = readyHire(['status' => ItemStatus::Failed, 'amount_minor' => null]);

    engine()->evaluate([$item->id]);

    expect($item->refresh()->status)->toBe(ItemStatus::Blocked);
});

it('never requests a transition to the same status, and fires nothing when nothing changes', function (): void {
    $item = readyHire(['amount_minor' => null]);
    engine()->evaluate([$item->id]);
    Event::fake([ItemBlocked::class, ItemQueued::class, ItemUnblocked::class]);
    $item->update(['currency' => 'GBP']);

    engine()->evaluate([$item->id]);
    engine()->evaluate([$item->id]);

    expect($item->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and($item->open_blocker_count)->toBe(2);
    Event::assertNothingDispatched();
});

it('skips hires whose countries are not resolved yet, and hires that are not open', function (): void {
    $unresolved = readyHire(['trip_scope_resolved_at' => null, 'amount_minor' => null]);
    $excluded = readyHire(['status' => ItemStatus::Excluded, 'excluded_at' => now(), 'exclusion_kind' => 'manual', 'amount_minor' => null]);
    $drafting = readyHire(['status' => ItemStatus::CreatingDraft, 'amount_minor' => null]);

    $summary = engine()->evaluate([$unresolved->id, $excluded->id, $drafting->id]);

    expect($summary->skipped)->toBe(3)
        ->and(ItemBlocker::query()->count())->toBe(0)
        ->and($unresolved->refresh()->status)->toBe(ItemStatus::Received);
});

it('fires the status events after commit, not before', function (): void {
    $toUnblock = readyHire(['amount_minor' => null]);
    $toBlock = readyHire(['currency' => 'GBP']);
    engine()->evaluate([$toUnblock->id]);
    $toUnblock->update(['amount_minor' => 5_000]);
    $fired = [];
    foreach ([ItemBlocked::class, ItemUnblocked::class, ItemQueued::class] as $event) {
        Event::listen($event, function (object $event) use (&$fired): void {
            $fired[] = class_basename($event).':'.$event->item->external_ref;
        });
    }

    DB::transaction(function () use ($toUnblock, $toBlock, &$fired): void {
        engine()->evaluate([$toUnblock->id, $toBlock->id]);

        expect($fired)->toBe([]);
    });

    expect($fired)->toEqualCanonicalizing([
        'ItemUnblocked:'.$toUnblock->external_ref,
        'ItemQueued:'.$toUnblock->external_ref,
        'ItemBlocked:'.$toBlock->external_ref,
    ]);
});

it('checks 200 hires with a fixed set of lookups and a bounded number of queries per hire', function (): void {
    $source = blockerWorld();
    $ids = BillableItem::factory()->count(200)->forSource($source)->resolved()->create(['service_started_at' => '2026-12-01 09:00:00'])->modelKeys();

    DB::enableQueryLog();
    engine()->evaluate($ids);
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    $lookups = static fn (string $table): int => count(array_filter($queries, static fn (string $sql): bool => str_starts_with($sql, 'select') && str_contains($sql, 'from `'.$table.'`')));
    expect($lookups('source_clients'))->toBe(1)
        ->and($lookups('item_locations'))->toBe(1)
        ->and($lookups('customer_mappings'))->toBe(1)
        ->and($lookups('merchant_charge_decisions'))->toBe(1)
        ->and($lookups('sources'))->toBe(1)
        ->and(count($queries))->toBeLessThanOrEqual(200 * 8 + 20);
});

it('keeps one open blocker per problem when another check of the same hire finishes first', function (): void {
    $item = readyHire(['amount_minor' => null]);
    $raced = false;

    // The other worker's check commits after this one loaded its context, before it locks the hire.
    DB::listen(function ($query) use (&$raced, $item): void {
        if (! $raced && str_contains($query->sql, 'from `merchant_charge_decisions`')) {
            $raced = true;
            engine()->evaluate([$item->id]);
        }
    });

    engine()->evaluate([$item->id]);

    expect($raced)->toBeTrue()
        ->and(openBlockerKeys($item))->toBe(['amount_invalid@pricing.full_revenue_inc_tax'])
        ->and(ItemBlocker::query()->where('billable_item_id', $item->id)->count())->toBe(1);
});

it('checks a freshly ingested hire only once its countries are resolved, never with an early country blocker', function (): void {
    blockerWorld();
    geoReferenceData();
    // The customer lookups ingest queues are tested in Customers\FindCustomerCandidatesTest.
    Queue::fake([ResolveItemCountriesJob::class, App\Jobs\FindCustomerCandidatesJob::class, App\Jobs\EnsureAdhocMappingJob::class]);
    $raw = cdsRaw('H1699');

    app(IngestPipeline::class)->receive(App\Models\Source::query()->where('key', 'cds')->sole(), User::factory()->create(), new RunData((string) Str::uuid(), 1, 1), [
        ['external_ref' => 'H1699', 'raw' => $raw],
    ]);
    $item = BillableItem::query()->where('external_ref', 'H1699')->sole();

    expect($item->status)->toBe(ItemStatus::Received)
        ->and(ItemBlocker::query()->count())->toBe(0);

    app(ResolveItemCountriesJob::class, ['itemId' => $item->id])->handle(app(App\Actions\Geo\ResolveItemCountries::class));

    expect($item->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and(openBlockerKeys($item))->toBe(['customer_not_linked@client.code'])
        ->and(ItemBlocker::query()->where('type', BlockerType::TripScopeUnresolved)->count())->toBe(0);
});
