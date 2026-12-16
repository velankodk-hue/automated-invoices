<?php

declare(strict_types=1);

use App\Actions\Ingest\ApplyPendingUpdate;
use App\Enums\ImportBatchStatus;
use App\Enums\ItemStatus;
use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Enums\TripScope;
use App\Events\ItemIngested;
use App\Events\ItemUpdatedFromSource;
use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Data\ReceiveResult;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Ingestion\RecordProcessor;
use App\Ingestion\SourceRegistry;
use App\Ingestion\Support\CanonicalItemHash;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use App\Models\Source;
use App\Models\SourceClient;
use App\Models\User;
use App\Support\AddressHash;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->source = cdsSource();
    $this->actor = User::factory()->create();
});

/**
 * Sends raw CDS records as one part of a new run; the queue runs synchronously in tests,
 * so stage 2 has run when this returns.
 *
 * @param  list<array<string, mixed>>  $raws
 */
function ingestRaw(Source $source, User $actor, array $raws, ?string $runId = null, int $batchIndex = 1, int $batchCount = 1): ReceiveResult
{
    $records = array_map(static fn (array $raw): array => ['external_ref' => $raw['hire']['hire_ref'] ?? null, 'raw' => $raw], $raws);

    return app(IngestPipeline::class)->receive($source, $actor, new RunData($runId ?? (string) Str::uuid(), $batchIndex, $batchCount), $records);
}

function rawRecordFor(string $ref): RawRecord
{
    return RawRecord::query()->where('external_ref', $ref)->latest('id')->firstOrFail();
}

function itemFor(string $ref): BillableItem
{
    return BillableItem::query()->where('external_ref', $ref)->firstOrFail();
}

function transformed(RawRecord $record): BillableItemData
{
    $item = app(SourceRegistry::class)->transformerFor($record->source)->transform($record)->item;

    return $item ?? throw new RuntimeException('The record does not transform.');
}

function setItemStatus(string $ref, ItemStatus $status): void
{
    DB::table('billable_items')->where('external_ref', $ref)->update(['status' => $status->value]);
}

it('creates a new item, its client and its locations from a new record', function (): void {
    Event::fake([ItemIngested::class]);

    $result = ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    $item = itemFor('H1699');
    $record = rawRecordFor('H1699');

    expect($record->status)->toBe(RawRecordStatus::Transformed)
        ->and($record->transformer_version)->toBe('cds-1')
        ->and($record->billable_item_id)->toBe($item->id)
        ->and($item->status)->toBe(ItemStatus::Received)
        ->and($item->amount_minor)->toBe(8500)
        ->and($item->currency)->toBe('EUR')
        ->and($item->trip_scope)->toBe(TripScope::Unresolved)
        ->and($item->import_batch_id)->toBe($result->batch->id)
        ->and($item->data_hash)->toBe(CanonicalItemHash::of(transformed($record)))
        ->and($item->latest_data_hash)->toBe($item->data_hash)
        ->and($item->pickup_address)->toStartWith('Novonesis')
        ->and($item->sourceClient->external_code)->toBe('DCP')
        ->and($item->locations()->orderBy('sequence')->get(['role', 'address_hash', 'is_placeholder', 'country_code'])->toArray())->toBe([
            ['role' => 'pickup', 'address_hash' => AddressHash::of('Novonesis - Avedøre, 1 Jernholmen, Hvidovre, Denmark, 2650'), 'is_placeholder' => false, 'country_code' => null],
            ['role' => 'dropoff', 'address_hash' => AddressHash::of('Copenhagen Airport (CPH), 6 Lufthavnsboulevarden, Kastrup, Denmark, 2770'), 'is_placeholder' => false, 'country_code' => null],
        ])
        ->and($result->batch->fresh()?->accepted_count)->toBe(1);

    Event::assertDispatched(ItemIngested::class, fn (ItemIngested $event): bool => $event->item->is($item));
});

it('stores the record raw first, even when the transform fails', function (): void {
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['hire' => ['pickup_time_zone' => 'Mars Standard Time']])]);

    $record = rawRecordFor('H1699');

    expect($record->status)->toBe(RawRecordStatus::Rejected)
        ->and($record->reason_code)->toBe(RawRecordReason::TransformError)
        ->and($record->errors)->toBe([['field' => 'hire.pickup_time_zone', 'message' => 'Unknown time zone "Mars Standard Time".']])
        ->and($record->payload['hire']['hire_ref'])->toBe('H1699')
        ->and(BillableItem::query()->count())->toBe(0);
});

it('marks a record with the same payload as a duplicate and changes nothing', function (): void {
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    $before = itemFor('H1699')->updated_at;

    $second = ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
        ->and(itemFor('H1699')->updated_at?->eq($before))->toBeTrue()
        ->and($second->batch->fresh()?->duplicate_count)->toBe(1)
        ->and(BillableItem::query()->count())->toBe(1);
});

it('refreshes a changed item that has no draft yet and replaces its locations', function (ItemStatus $status): void {
    Event::fake([ItemUpdatedFromSource::class]);
    ingestRaw($this->source, $this->actor, [cdsRaw('H1720')]);
    setItemStatus('H1720', $status);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1720', [
        'report_row' => ['fullRevenueIncTax' => 250.0],
        'hire' => ['stops' => [['stop_no' => 0, 'address' => 'Tivoli, Vesterbrogade 3, København, Denmark, 1630']]],
    ])]);

    $item = itemFor('H1720');

    expect(rawRecordFor('H1720')->status)->toBe(RawRecordStatus::Updated)
        ->and($item->amount_minor)->toBe(25000)
        ->and($item->status)->toBe($status)
        ->and($item->data_hash)->toBe(CanonicalItemHash::of(transformed(rawRecordFor('H1720'))))
        ->and($item->latest_data_hash)->toBe($item->data_hash)
        ->and($item->locations()->orderBy('sequence')->pluck('address')->all())->toBe([
            'Borgergade 11, Copenhagen Municipality, Denmark, 1123',
            'Tivoli, Vesterbrogade 3, København, Denmark, 1630',
            'Borgergade 11, Copenhagen Municipality, Denmark, 1123',
        ]);

    Event::assertDispatched(ItemUpdatedFromSource::class);
})->with([
    'received' => [ItemStatus::Received],
    'blocked' => [ItemStatus::Blocked],
    'queued' => [ItemStatus::Queued],
    'failed' => [ItemStatus::Failed],
]);

it('flags a change after the draft was created and leaves the item as it was', function (): void {
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    setItemStatus('H1699', ItemStatus::DraftCreated);

    $second = ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);
    $item = itemFor('H1699');

    expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::ChangedAfterDraft)
        ->and(rawRecordFor('H1699')->billable_item_id)->toBe($item->id)
        ->and($item->changed_after_draft_at)->not->toBeNull()
        ->and($item->amount_minor)->toBe(8500)
        ->and($second->batch->fresh()?->changed_after_draft_count)->toBe(1);
});

it('treats a change sent again after the draft as a duplicate and reports the sent amount', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Europe/Copenhagen'));
    $this->source->update(['import_window_days' => 14]);
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    setItemStatus('H1699', ItemStatus::DraftCreated);
    $changed = cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]]);

    ingestRaw($this->source, $this->actor, [$changed]);
    $flaggedAt = itemFor('H1699')->changed_after_draft_at;
    $this->travel(1)->minute();
    $again = ingestRaw($this->source, $this->actor, [$changed]);

    $knownRefs = collect(app(App\Ingestion\SyncState::class)->for($this->source)['known_refs'])->keyBy('external_ref');

    expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
        ->and($again->batch->fresh()?->changed_after_draft_count)->toBe(0)
        ->and(itemFor('H1699')->changed_after_draft_at?->eq($flaggedAt))->toBeTrue()
        ->and(itemFor('H1699')->amount_minor)->toBe(8500)
        ->and($knownRefs['H1699']['amount'])->toBe('99.00');
});

it('treats a change back to the drafted data as a duplicate', function (): void {
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    setItemStatus('H1699', ItemStatus::DraftCreated);
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
        ->and(itemFor('H1699')->latest_amount_minor)->toBe(8500);
});

describe('change detection compares the transformed data, not the raw payload', function (): void {
    it('treats the same hire with its amounts written another way as a duplicate', function (Closure $format): void {
        ingestRaw($this->source, $this->actor, [cdsRawWithMoneyAs('H1699', threeDecimals(...))]);
        $first = rawRecordFor('H1699');
        $before = itemFor('H1699')->updated_at;

        $second = ingestRaw($this->source, $this->actor, [cdsRawWithMoneyAs('H1699', $format)]);

        expect(rawRecordFor('H1699')->payload_hash)->not->toBe($first->payload_hash)
            ->and(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
            ->and($second->batch->fresh()?->duplicate_count)->toBe(1)
            ->and(itemFor('H1699')->updated_at?->eq($before))->toBeTrue();
    })->with('number formats');

    it('takes over a change to fields outside the hash while there is no draft, as a duplicate', function (): void {
        Event::fake([ItemUpdatedFromSource::class]);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
        $changed = cdsRaw('H1699', ['hire' => ['vehicle_booked' => ['type' => 'First Class Sedan']], 'report_row' => ['fullCost' => 70.0]]);

        ingestRaw($this->source, $this->actor, [$changed]);

        expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
            ->and(itemFor('H1699')->vehicle_type)->toBe('First Class Sedan')
            ->and(itemFor('H1699')->cost_minor)->toBe(7000)
            ->and(itemFor('H1699')->payload['hire']['vehicle_booked']['type'] ?? null)->toBe('First Class Sedan');

        Event::assertNotDispatched(ItemUpdatedFromSource::class);
    });

    it('leaves a drafted item alone when only fields outside the hash change', function (): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
        setItemStatus('H1699', ItemStatus::DraftCreated);

        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullCost' => 70.0]])]);

        expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
            ->and(itemFor('H1699')->cost_minor)->toBe(6700);
    });

    it('treats a change to a raw field outside the invoice data as a duplicate', function (): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['hire' => ['revision_no' => 42, 'revised_at' => '2026-12-14T09:00']])]);

        expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate);
    });

    it('treats a real change as updated, or as changed after draft once drafted', function (Closure $change, ItemStatus $status, RawRecordStatus $expected): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1720')]);
        setItemStatus('H1720', $status);

        ingestRaw($this->source, $this->actor, [$change(cdsRaw('H1720'))]);

        expect(rawRecordFor('H1720')->status)->toBe($expected);
    })->with([
        'amount' => [static fn (array $raw): array => array_replace_recursive($raw, ['report_row' => ['fullRevenueIncTax' => 99.0]])],
        'address' => [static fn (array $raw): array => array_replace_recursive($raw, ['hire' => ['dropoff_address' => 'Tivoli, Vesterbrogade 3, København, Denmark, 1630']])],
        'stop order' => [static function (array $raw): array {
            $raw['hire']['stops'] = array_map(static fn (array $stop): array => [...$stop, 'stop_no' => 2 - $stop['stop_no']], $raw['hire']['stops']);

            return $raw;
        }],
    ])->with([
        'no draft' => [ItemStatus::Received, RawRecordStatus::Updated],
        'draft created' => [ItemStatus::DraftCreated, RawRecordStatus::ChangedAfterDraft],
    ]);

    it('treats a change after the draft, sent again in another number format, as a duplicate', function (Closure $format): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
        setItemStatus('H1699', ItemStatus::DraftCreated);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => threeDecimals(99.0)]])]);
        $changed = rawRecordFor('H1699');

        $again = ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => $format(99.0)]])]);

        expect(rawRecordFor('H1699')->payload_hash)->not->toBe($changed->payload_hash)
            ->and(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
            ->and($again->batch->fresh()?->changed_after_draft_count)->toBe(0);
    })->with('number formats');
});

describe('a change while the draft is being created', function (): void {
    beforeEach(function (): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
        setItemStatus('H1699', ItemStatus::CreatingDraft);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);
    });

    it('is deferred and the item is flagged, not touched', function (): void {
        $item = itemFor('H1699');

        expect(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Deferred)
            ->and($item->pending_update_at)->not->toBeNull()
            ->and($item->amount_minor)->toBe(8500)
            ->and(rawRecordFor('H1699')->importBatch->deferred_count)->toBe(1);
    });

    it('waits while the draft is still being created', function (): void {
        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBeNull()
            ->and(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Deferred);
    });

    it('becomes changed after draft once the draft exists', function (): void {
        setItemStatus('H1699', ItemStatus::DraftCreated);

        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBe(RawRecordStatus::ChangedAfterDraft);

        $item = itemFor('H1699');
        $batch = rawRecordFor('H1699')->importBatch;

        expect($item->pending_update_at)->toBeNull()
            ->and($item->changed_after_draft_at)->not->toBeNull()
            ->and($item->amount_minor)->toBe(8500)
            ->and($batch->deferred_count)->toBe(0)
            ->and($batch->changed_after_draft_count)->toBe(1);
    });

    it('is applied as an update when the draft failed, so a retry uses the new data', function (ItemStatus $status): void {
        setItemStatus('H1699', $status);

        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBe(RawRecordStatus::Updated)
            ->and(itemFor('H1699')->amount_minor)->toBe(9900)
            ->and(itemFor('H1699')->pending_update_at)->toBeNull();
    })->with([
        'failed' => [ItemStatus::Failed],
        'blocked' => [ItemStatus::Blocked],
    ]);

    it('applies only the latest of several deferred records; older ones are superseded', function (): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 120.0]])]);
        setItemStatus('H1699', ItemStatus::Failed);

        app(ApplyPendingUpdate::class)->handle(itemFor('H1699'));

        $records = RawRecord::query()->where('external_ref', 'H1699')->orderBy('id')->get();

        expect(itemFor('H1699')->amount_minor)->toBe(12000)
            ->and($records->map(fn (RawRecord $record): array => [$record->status, $record->reason_code])->all())->toBe([
                [RawRecordStatus::Transformed, null],
                [RawRecordStatus::Updated, RawRecordReason::Superseded],
                [RawRecordStatus::Updated, null],
            ])
            ->and(ImportBatch::query()->sum('deferred_count'))->toEqual(0);
    });

    it('never offers a superseded record for transforming again', function (): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 120.0]])]);
        // The latest is rejected, so the superseded one is too.
        DB::table('sources')->update(['importable_statuses' => json_encode(['No Show'])]);
        setItemStatus('H1699', ItemStatus::Failed);

        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBe(RawRecordStatus::Rejected);

        $superseded = RawRecord::query()->where('reason_code', RawRecordReason::Superseded)->sole();

        expect($superseded->status)->toBe(RawRecordStatus::Rejected)
            ->and(App\Actions\Ingest\RetransformRawRecord::isEligible($superseded))->toBeFalse();
    });
});

it('rejects a status that is not importable as a filter, not an error', function (): void {
    $result = ingestRaw($this->source, $this->actor, [cdsRaw('H1727')]);
    $record = rawRecordFor('H1727');

    expect($record->status)->toBe(RawRecordStatus::Rejected)
        ->and($record->reason_code)->toBe(RawRecordReason::StatusNotImportable)
        ->and($record->reason_code?->isDataError())->toBeFalse()
        ->and(app(IngestPipeline::class)->finish($this->source, (string) $result->batch->client_run_id, 0)->status)->toBe(ImportBatchStatus::Completed->value);
});

it('rejects a service before the cut-over date', function (): void {
    $this->source->update(['cut_over_date' => '2026-12-01']);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect(rawRecordFor('H1699')->reason_code)->toBe(RawRecordReason::BeforeCutOver);
});

it('rejects everything while the cut-over date is not set', function (): void {
    $this->source->update(['cut_over_date' => null]);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect(rawRecordFor('H1699')->reason_code)->toBe(RawRecordReason::ConfigurationError);
});

it('compares the cut-over with the service date in Copenhagen', function (string $pickup, ?RawRecordReason $reason): void {
    $this->source->update(['cut_over_date' => '2026-12-01']);

    // GMT Standard Time: 23:30 London is 00:30 the next day in Copenhagen.
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['hire' => ['pickup_at' => $pickup, 'pickup_time_zone' => 'GMT Standard Time']])]);

    expect(rawRecordFor('H1699')->reason_code)->toBe($reason);
})->with([
    '00:30 Copenhagen on the cut-over day' => ['2026-11-30T23:30', null],
    '23:30 Copenhagen the day before' => ['2026-11-30T22:30', RawRecordReason::BeforeCutOver],
]);

it('rejects invalid canonical data and closes the batch with errors', function (): void {
    $result = ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => -5.0]])]);

    expect(rawRecordFor('H1699')->reason_code)->toBe(RawRecordReason::InvalidData)
        ->and(rawRecordFor('H1699')->errors)->toBe([['field' => 'amount', 'message' => 'The amount is negative.']])
        ->and(app(IngestPipeline::class)->finish($this->source, (string) $result->batch->client_run_id, 0)->status)->toBe(ImportBatchStatus::CompletedWithErrors->value);
});

it('excludes the items of an excluded client at ingest', function (): void {
    SourceClient::factory()->excluded()->create(['source_id' => $this->source->id, 'external_code' => 'DCP']);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    $item = itemFor('H1699');

    expect($item->status)->toBe(ItemStatus::Excluded)
        ->and($item->excluded_reason)->toBe('client excluded')
        ->and($item->excluded_by)->toBeNull()
        ->and($item->excluded_at)->not->toBeNull();
});

it('stores the email and phone the task adds to raw.client from find_client', function (): void {
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['client' => ['email' => 'billing@dcp.example', 'phone' => '+45 00 00 00 00']])]);

    expect(SourceClient::query()->where('external_code', 'DCP')->sole())
        ->email->toBe('billing@dcp.example')
        ->phone->toBe('+45 00 00 00 00');
});

it('keeps a client\'s email when the source sends none, and refreshes its name', function (): void {
    SourceClient::factory()->create(['source_id' => $this->source->id, 'external_code' => 'DCP', 'name' => 'Old name', 'email' => 'billing@dcp.test']);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    $client = SourceClient::query()->where('external_code', 'DCP')->sole();

    expect($client->name)->toBe('DCP Solutions GmbH')
        ->and($client->email)->toBe('billing@dcp.test')
        ->and($client->raw_payload)->toBe(['client_code' => 'DCP', 'client_name' => 'DCP Solutions GmbH']);
});

it('refuses a record whose batch belongs to another source', function (): void {
    $other = Source::factory()->create();
    $batch = ImportBatch::factory()->create(['source_id' => $other->id]);
    $record = RawRecord::factory()->create(['import_batch_id' => $batch->id, 'source_id' => $this->source->id, 'external_ref' => 'H1699', 'payload' => cdsRaw('H1699')]);

    app(RecordProcessor::class)->process($record->id);

    expect($record->fresh()?->reason_code)->toBe(RawRecordReason::SourceMismatch)
        ->and(BillableItem::query()->count())->toBe(0);
});

it('refuses to update an item whose client belongs to another source', function (): void {
    $foreignClient = SourceClient::factory()->create(['source_id' => Source::factory()->create()->id]);
    BillableItem::factory()->forSource($this->source)->create(['external_ref' => 'H1699', 'source_client_id' => $foreignClient->id]);

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect(rawRecordFor('H1699')->reason_code)->toBe(RawRecordReason::SourceMismatch);
});

it('treats an insert that collides with a concurrent one as the existing item', function (): void {
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    $existing = itemFor('H1699');
    $row = (array) DB::table('billable_items')->where('id', $existing->id)->first();
    DB::table('item_locations')->where('billable_item_id', $existing->id)->delete();
    DB::table('item_blockers')->where('billable_item_id', $existing->id)->delete();
    DB::table('raw_records')->update(['billable_item_id' => null]);
    DB::table('billable_items')->delete();

    // Another worker inserts the same hire right after this one looked for it and found nothing.
    $inserted = false;
    DB::listen(function (QueryExecuted $query) use (&$inserted, $row): void {
        if (! $inserted && str_contains($query->sql, 'from `billable_items`') && str_contains($query->sql, 'for update')) {
            $inserted = true;
            DB::table('billable_items')->insert([...$row, 'id' => null, 'ulid' => strtolower((string) Str::ulid())]);
        }
    });

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect($inserted)->toBeTrue()
        ->and(rawRecordFor('H1699')->status)->toBe(RawRecordStatus::Duplicate)
        ->and(BillableItem::query()->count())->toBe(1);
});

it('fires the ingest events only after the transaction commits', function (): void {
    $baseline = DB::transactionLevel();
    $levels = [];
    Event::listen(ItemIngested::class, function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

    expect($levels)->toBe([$baseline]);
});

it('stores a repeated part once and answers it the same way', function (): void {
    $runId = (string) Str::uuid();

    $first = ingestRaw($this->source, $this->actor, [cdsRaw('H1699'), cdsRaw('H1723')], $runId, 1, 2);
    $again = ingestRaw($this->source, $this->actor, [cdsRaw('H1699'), cdsRaw('H1723')], $runId, 1, 2);

    expect($again->alreadyReceived)->toBeTrue()
        ->and(array_map(fn (App\Ingestion\Data\ReceivedRecord $record): array => $record->toArray(), $again->records))->toBe(array_map(fn (App\Ingestion\Data\ReceivedRecord $record): array => $record->toArray(), $first->records))
        ->and(RawRecord::query()->count())->toBe(2)
        ->and($again->batch->received_count)->toBe(2)
        ->and($again->batch->batches_received)->toBe(1);
});

it('stores a malformed record as rejected without a ref, so it never dedupes against a real hire', function (): void {
    $result = app(IngestPipeline::class)->receive($this->source, $this->actor, new RunData((string) Str::uuid(), 1, 1), [
        ['raw' => cdsRaw('H1699')],
        ['external_ref' => 'H1723', 'raw' => ['client' => ['client_code' => 'ELI']]],
        ['external_ref' => 'H1725', 'raw' => cdsRaw('H1725')],
    ]);

    $records = RawRecord::query()->orderBy('id')->get();

    expect(array_map(fn (App\Ingestion\Data\ReceivedRecord $record): string => $record->result, $result->records))->toBe(['rejected', 'rejected', 'received'])
        ->and($records[0]->external_ref)->toBeNull()
        ->and($records[0]->reason_code)->toBe(RawRecordReason::InvalidRecord)
        ->and($records[1]->errors)->toContain(['field' => 'raw.hire', 'message' => 'raw.hire must be a non-empty object.'])
        ->and($records[2]->status)->toBe(RawRecordStatus::Transformed)
        ->and($result->batch->fresh()?->rejected_count)->toBe(2)
        ->and(app(IngestPipeline::class)->finish($this->source, (string) $result->batch->client_run_id, 0)->status)->toBe(ImportBatchStatus::CompletedWithErrors->value);
});

it('keeps the run open when a part arrives between the pending check and the lock', function (): void {
    $runId = (string) Str::uuid();
    ingestRaw($this->source, $this->actor, [cdsRaw('H1699')], $runId, 1, 2);
    Illuminate\Support\Facades\Queue::fake();
    $counts = 0;

    DB::listen(function (QueryExecuted $query) use (&$counts): void {
        if (str_contains($query->sql, 'count(*)') && str_contains($query->sql, 'raw_records') && ++$counts === 2) {
            // Committed by a concurrent submit_records right after finish's own check.
            $batch = ImportBatch::query()->sole();
            RawRecord::query()->create([
                'import_batch_id' => $batch->id, 'source_id' => $batch->source_id, 'batch_index' => 2,
                'external_ref' => 'H1723', 'payload' => cdsRaw('H1723'), 'payload_hash' => App\Support\PayloadHash::of(cdsRaw('H1723')),
                'status' => RawRecordStatus::Pending, 'received_at' => now(),
            ]);
        }
    });

    $summary = app(IngestPipeline::class)->finish($this->source, $runId, 0);

    expect($summary->status)->toBe('processing')
        ->and(ImportBatch::query()->sole()->finished_at)->toBeNull();
    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\TransformBatchJob::class);
});

it('leaves a record pending when the database deadlocks, so the job retries it', function (): void {
    $runId = (string) Str::uuid();
    $records = [['external_ref' => 'H1699', 'raw' => cdsRaw('H1699')]];
    app(IngestPipeline::class)->receive($this->source, $this->actor, new RunData($runId, 1, 1), $records, dispatch: false);
    $id = rawRecordFor('H1699')->id;

    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert into `source_clients`')) {
            throw new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');
        }
    });

    expect(fn () => app(RecordProcessor::class)->process($id))->toThrow(PDOException::class)
        ->and(RawRecord::query()->findOrFail($id)->status)->toBe(RawRecordStatus::Pending);
});

it('logs a failed record without the exception message, which can hold personal data', function (): void {
    $runId = (string) Str::uuid();
    app(IngestPipeline::class)->receive($this->source, $this->actor, new RunData($runId, 1, 1), [['external_ref' => 'H1699', 'raw' => cdsRaw('H1699')]], dispatch: false);
    $id = rawRecordFor('H1699')->id;
    Illuminate\Support\Facades\Log::spy();

    DB::listen(function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'insert into `source_clients`')) {
            throw new RuntimeException('secret@example.com');
        }
    });

    expect(app(RecordProcessor::class)->process($id))->toBe(RawRecordStatus::Rejected);

    Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(
        fn (string $message, array $context): bool => ! str_contains((string) json_encode($context), 'secret@example.com')
            && $context['exception'] === RuntimeException::class,
    );
});

it('expires the transform job\'s unique lock, so a lost job can be dispatched again', function (): void {
    $attributes = new ReflectionClass(App\Jobs\TransformBatchJob::class)->getAttributes(Illuminate\Queue\Attributes\UniqueFor::class);

    expect($attributes)->toHaveCount(1)
        ->and($attributes[0]->newInstance()->uniqueFor)->toBeGreaterThan(0);
});

describe('a change that goes back to the draft\'s data', function (): void {
    beforeEach(function (): void {
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);
    });

    function draftFor(BillableItem $item, ?string $dataHash = null): App\Models\Invoice
    {
        // A disconnected agreement, so the ingest doesn't try to link clients in e-conomic.
        return App\Models\Invoice::factory()->draftCreated(1)->create(['economic_agreement_id' => App\Models\EconomicAgreement::factory()->invalid(), 'billable_item_id' => $item->id, 'reference' => $item->external_ref, 'data_hash' => $dataHash ?? $item->data_hash]);
    }

    it('drops the deferred change when the source sends the old data while the draft is being created', function (): void {
        setItemStatus('H1699', ItemStatus::CreatingDraft);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);
        $deferred = rawRecordFor('H1699');

        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

        expect($deferred->refresh())->status->toBe(RawRecordStatus::Duplicate)->reason_code->toBe(RawRecordReason::Reverted)
            ->and(itemFor('H1699')->pending_update_at)->toBeNull()
            ->and(ImportBatch::query()->sum('deferred_count'))->toEqual(0);

        setItemStatus('H1699', ItemStatus::DraftCreated);

        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBeNull()
            ->and(itemFor('H1699')->changed_after_draft_at)->toBeNull();
    });

    it('does not flag a deferred change whose data equals the draft\'s', function (): void {
        setItemStatus('H1699', ItemStatus::CreatingDraft);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);
        $deferred = rawRecordFor('H1699');
        // The draft was built from the changed data (it was applied before the job snapshotted).
        draftFor(itemFor('H1699'), app(App\Ingestion\RecordPreview::class)->dataHash($deferred));
        setItemStatus('H1699', ItemStatus::DraftCreated);

        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBe(RawRecordStatus::Duplicate)
            ->and($deferred->refresh()->reason_code)->toBe(RawRecordReason::Reverted)
            ->and(itemFor('H1699'))->changed_after_draft_at->toBeNull()->pending_update_at->toBeNull();
    });

    it('flags a deferred change whose data differs from the draft\'s', function (): void {
        setItemStatus('H1699', ItemStatus::CreatingDraft);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);
        draftFor(itemFor('H1699'));
        setItemStatus('H1699', ItemStatus::DraftCreated);

        expect(app(ApplyPendingUpdate::class)->handle(itemFor('H1699')))->toBe(RawRecordStatus::ChangedAfterDraft)
            ->and(itemFor('H1699')->changed_after_draft_at)->not->toBeNull();
    });

    it('clears the changed-after-draft flag when the source reverts, with a History entry', function (): void {
        draftFor(itemFor('H1699'));
        setItemStatus('H1699', ItemStatus::DraftCreated);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);
        expect(itemFor('H1699')->changed_after_draft_at)->not->toBeNull();

        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

        $item = itemFor('H1699');
        $entry = Spatie\Activitylog\Models\Activity::query()->where('event', App\Enums\AuditEvent::ChangeReverted->value)->sole();

        expect($item->changed_after_draft_at)->toBeNull()
            ->and(rawRecordFor('H1699'))->status->toBe(RawRecordStatus::Duplicate)->reason_code->toBe(RawRecordReason::Reverted)
            ->and($entry->subject_id)->toBe($item->id)
            ->and(App\Enums\AuditEvent::ChangeReverted->label())->toBe(__('Change reverted in CDS, data matches the draft again'));
    });

    it('keeps the flag when the draft was updated to other data since', function (): void {
        draftFor(itemFor('H1699'), str_repeat('a', 64));
        setItemStatus('H1699', ItemStatus::DraftCreated);
        ingestRaw($this->source, $this->actor, [cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]])]);

        ingestRaw($this->source, $this->actor, [cdsRaw('H1699')]);

        expect(itemFor('H1699')->changed_after_draft_at)->not->toBeNull();
    });
});
