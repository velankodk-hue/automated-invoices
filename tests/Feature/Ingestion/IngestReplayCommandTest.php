<?php

declare(strict_types=1);

use App\Enums\ImportBatchStatus;
use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use App\Models\User;

const RECORDS_FIXTURE = __DIR__.'/../../Fixtures/cds/records.json';

beforeEach(function (): void {
    $this->source = cdsSource();
});

it('replays the fixture file with the expected result per record', function (): void {
    $this->artisan('ingest:replay', ['file' => RECORDS_FIXTURE, '--source' => 'cds'])
        ->expectsOutputToContain('completed')
        ->assertSuccessful();

    $results = RawRecord::query()->orderBy('id')->get()
        ->mapWithKeys(fn (RawRecord $record): array => [(string) $record->external_ref => [$record->status, $record->reason_code]])
        ->all();

    expect($results)->toBe([
        'H1699' => [RawRecordStatus::Transformed, null],
        'H1720' => [RawRecordStatus::Transformed, null],
        'H1723' => [RawRecordStatus::Transformed, null],
        'H1725' => [RawRecordStatus::Transformed, null],
        'H1727' => [RawRecordStatus::Rejected, RawRecordReason::StatusNotImportable],
    ])
        ->and(BillableItem::query()->orderBy('external_ref')->pluck('amount_minor', 'external_ref')->all())
        ->toBe(['H1699' => 8500, 'H1720' => null, 'H1723' => 13500, 'H1725' => 14500])
        ->and(BillableItem::query()->where('external_ref', 'H1720')->sole()->locations()->count())->toBe(5)
        ->and(ImportBatch::query()->sole()->status)->toBe(ImportBatchStatus::Completed)
        ->and(ImportBatch::query()->sole()->declared_total_minor)->toBe(126500)
        ->and(ImportBatch::query()->sole()->creator->email)->toBe('cds-scheduler@service.invalid');
});

it('finds only duplicates when the file is replayed again', function (): void {
    $this->artisan('ingest:replay', ['file' => RECORDS_FIXTURE])->assertSuccessful();
    $this->artisan('ingest:replay', ['file' => RECORDS_FIXTURE])->assertSuccessful();

    $second = ImportBatch::query()->latest('id')->firstOrFail();

    expect($second->duplicate_count)->toBe(4)
        ->and($second->rejected_count)->toBe(1)
        ->and(BillableItem::query()->count())->toBe(4)
        ->and(User::query()->where('service_source_id', $this->source->id)->count())->toBe(1);
});

it('stores nothing new when replayed with the same run id', function (): void {
    $runId = '9f1c5d2e-3b4a-4c6d-8e7f-0a1b2c3d4e5f';

    $this->artisan('ingest:replay', ['file' => RECORDS_FIXTURE, '--run-id' => $runId])->assertSuccessful();
    $this->artisan('ingest:replay', ['file' => RECORDS_FIXTURE, '--run-id' => strtoupper($runId)])->assertSuccessful();

    expect(RawRecord::query()->count())->toBe(5)
        ->and(ImportBatch::query()->count())->toBe(1);
});

it('refuses an unknown source or file', function (array $arguments): void {
    $this->artisan('ingest:replay', $arguments)->assertFailed();
})->with([
    'unknown source' => [['file' => RECORDS_FIXTURE, '--source' => 'nope']],
    'missing file' => [['file' => '/nonexistent.json']],
    'bad run id' => [['file' => RECORDS_FIXTURE, '--run-id' => 'run-1']],
]);
