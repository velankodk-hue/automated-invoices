<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\RawRecord;

/**
 * Deferred records: changes that arrived while a hire's draft was being built. Run inside the
 * caller's transaction, with the hire locked.
 */
final readonly class DeferredRecords
{
    /**
     * Closes the hire's open deferred records without applying them: each takes $status (the
     * result it would count as) with $reason, and moves from the deferred counter of its batch
     * to that result's counter.
     *
     * @param  list<int>|null  $onlyIds  null: all of the hire's deferred records
     * @return int how many were closed
     */
    public function close(BillableItem $item, RawRecordStatus $status, RawRecordReason $reason, ?array $onlyIds = null): int
    {
        $records = RawRecord::query()
            ->where('billable_item_id', $item->id)
            ->where('status', RawRecordStatus::Deferred)
            ->when($onlyIds !== null, fn ($query) => $query->whereIn('id', $onlyIds ?? []))
            ->lockForUpdate()
            ->get();

        foreach ($records as $record) {
            $record->fill(['status' => $status, 'reason_code' => $reason])->save();
            ImportBatch::query()->whereKey($record->import_batch_id)->decrement('deferred_count');

            $counter = $status->batchCounter();
            if ($counter !== null) {
                ImportBatch::query()->whereKey($record->import_batch_id)->increment($counter);
            }
        }

        return $records->count();
    }
}
