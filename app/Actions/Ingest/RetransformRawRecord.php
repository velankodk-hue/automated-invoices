<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Ingestion\RecordProcessor;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Runs a rejected record through the current transformer and rules again (after a fix to
 * the transformer, the source settings or the client). Malformed records can't be: there
 * is no complete payload to transform.
 */
final readonly class RetransformRawRecord
{
    public function __construct(private RecordProcessor $processor) {}

    public static function isEligible(RawRecord $record): bool
    {
        // A superseded record holds older data than the one applied after it.
        return $record->status === RawRecordStatus::Rejected
            && ! in_array($record->reason_code, [RawRecordReason::InvalidRecord, RawRecordReason::Superseded], true);
    }

    /**
     * @throws ValidationException when the record is not a re-transformable rejection
     */
    public function handle(RawRecord $record): RawRecordStatus
    {
        DB::transaction(function () use ($record): void {
            $locked = RawRecord::query()->lockForUpdate()->findOrFail($record->id);

            if (! self::isEligible($locked)) {
                throw ValidationException::withMessages(['record' => __('Only rejected records can be transformed again.')]);
            }

            $locked->fill(['status' => RawRecordStatus::Pending, 'reason_code' => null, 'errors' => null])->save();
            ImportBatch::query()->whereKey($locked->import_batch_id)->decrement('rejected_count');
        });

        return $this->processor->process($record->id) ?? RawRecordStatus::Pending;
    }
}
