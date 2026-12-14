<?php

declare(strict_types=1);

use App\Actions\Ingest\RehashBillableItems;
use App\Enums\ItemStatus;
use App\Enums\RawRecordStatus;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Models\BillableItem;
use App\Models\RawRecord;
use App\Models\User;
use App\Support\PayloadHash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->source = cdsSource();
    $this->actor = User::factory()->create();
});

/**
 * @param  array<string, mixed>  $raw
 */
function sendToPipeline(array $raw): RawRecordStatus
{
    $pipeline = app(IngestPipeline::class);
    $pipeline->receive(test()->source, test()->actor, new RunData((string) Str::uuid(), 1, 1), [['external_ref' => $raw['hire']['hire_ref'], 'raw' => $raw]]);

    return RawRecord::query()->latest('id')->firstOrFail()->status;
}

/**
 * The hashes as they were before the migration: the raw payload hash on the item.
 */
function withRawPayloadHashes(): void
{
    BillableItem::query()->get()->each(function (BillableItem $item): void {
        $hash = PayloadHash::of($item->payload);
        DB::table('billable_items')->where('id', $item->id)->update([
            'data_hash' => $hash,
            'latest_data_hash' => $item->latest_data_hash === null ? null : $hash,
        ]);
    });
}

it('rehashes items from their data, so the next run finds them unchanged', function (Closure $format): void {
    sendToPipeline(cdsRawWithMoneyAs('H1699', threeDecimals(...)));
    sendToPipeline(cdsRaw('H1720'));
    $updatedAt = BillableItem::query()->orderBy('id')->pluck('updated_at')->map(fn ($at): string => (string) $at)->all();
    $expected = BillableItem::query()->orderBy('id')->pluck('data_hash')->all();
    withRawPayloadHashes();

    expect(app(RehashBillableItems::class)->handle())->toBe(['rehashed' => 2, 'untransformable' => 0])
        ->and(BillableItem::query()->orderBy('id')->pluck('data_hash')->all())->toBe($expected)
        ->and(BillableItem::query()->orderBy('id')->pluck('updated_at')->map(fn ($at): string => (string) $at)->all())->toBe($updatedAt)
        ->and(sendToPipeline(cdsRawWithMoneyAs('H1699', $format)))->toBe(RawRecordStatus::Duplicate);
})->with('number formats');

it('takes the latest hash from the newest record that reached the item', function (): void {
    sendToPipeline(cdsRaw('H1699'));
    DB::table('billable_items')->update(['status' => ItemStatus::DraftCreated->value]);
    $changed = cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]]);
    sendToPipeline($changed);
    $expected = BillableItem::query()->sole()->only(['data_hash', 'latest_data_hash']);
    withRawPayloadHashes();

    app(RehashBillableItems::class)->handle();

    expect(BillableItem::query()->sole()->only(['data_hash', 'latest_data_hash']))->toBe($expected)
        ->and($expected['data_hash'])->not->toBe($expected['latest_data_hash'])
        ->and(sendToPipeline($changed))->toBe(RawRecordStatus::Duplicate);
});

it('keeps a null latest hash null', function (): void {
    sendToPipeline(cdsRaw('H1699'));
    DB::table('billable_items')->update(['latest_data_hash' => null]);

    app(RehashBillableItems::class)->handle();

    expect(BillableItem::query()->sole()->latest_data_hash)->toBeNull();
});

it('gives an item whose payload no longer transforms a hash that only a change can follow', function (): void {
    sendToPipeline(cdsRaw('H1699'));
    $payload = ['hire' => ['hire_ref' => 'H1699']];
    DB::table('billable_items')->update(['payload' => json_encode($payload)]);

    expect(app(RehashBillableItems::class)->handle())->toBe(['rehashed' => 0, 'untransformable' => 1])
        ->and(BillableItem::query()->sole()->data_hash)->toBe(PayloadHash::of($payload))
        ->and(sendToPipeline(cdsRaw('H1699')))->toBe(RawRecordStatus::Updated);
});

it('falls back to the raw hash when the source\'s transformer cannot be resolved', function (): void {
    sendToPipeline(cdsRaw('H1699'));
    DB::table('sources')->update(['transformer' => 'App\\Missing\\Transformer']);

    expect(app(RehashBillableItems::class)->handle())->toBe(['rehashed' => 0, 'untransformable' => 1])
        ->and(BillableItem::query()->sole()->data_hash)->toBe(PayloadHash::of(cdsRaw('H1699')));
});

it('is run by ingest:rehash, which reports items that no longer transform', function (): void {
    sendToPipeline(cdsRaw('H1699'));
    DB::table('billable_items')->update(['payload' => json_encode(['hire' => []])]);

    $this->artisan('ingest:rehash')
        ->expectsOutputToContain('Rehashed 0 items.')
        ->expectsOutputToContain('1 items no longer transform')
        ->assertSuccessful();
});
