<?php

declare(strict_types=1);

namespace App\Actions\Ingest;

use App\Enums\ItemStatus;
use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Ingestion\DeferredRecords;
use App\Ingestion\RecordPreview;
use App\Ingestion\RecordProcessor;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use Illuminate\Support\Facades\DB;

/**
 * Applies a change that arrived while the item's draft was being created (a deferred raw
 * record), once the draft job is done. Phase 8's draft job calls it:
 * - draft created → the item is flagged changed_after_draft (staff decide);
 * - failed, blocked or anything else → the latest record is applied as a normal update,
 *   so a retry never drafts from stale data;
 * - still creating_draft → nothing yet.
 * Older deferred records end with the same status, reason "superseded". When the latest record
 * holds the data the draft was built from (the source changed and changed back), nothing is
 * applied: every deferred record ends as a duplicate, reason "reverted".
 */
final readonly class ApplyPendingUpdate
{
    public function __construct(
        private RecordProcessor $processor,
        private RecordPreview $preview,
        private DeferredRecords $deferredRecords,
    ) {}

    /**
     * @return RawRecordStatus|null the latest record's result (duplicate after a revert); null when there was nothing
     */
    public function handle(BillableItem $item): ?RawRecordStatus
    {
        /** @var array{0: RawRecord|null, 1: list<int>}|null $claimed */
        $claimed = DB::transaction(function () use ($item): ?array {
            $locked = BillableItem::query()->with('invoice')->lockForUpdate()->findOrFail($item->id);

            if ($locked->status === ItemStatus::CreatingDraft) {
                return null;
            }

            $deferred = RawRecord::query()
                ->with('source')
                ->where('billable_item_id', $locked->id)
                ->where('status', RawRecordStatus::Deferred)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            // Back to what the item holds, so the claimed record is processed as the change it is
            // rather than as a repeat of the latest values it set itself.
            $locked->forceFill([
                'pending_update_at' => null,
                'latest_data_hash' => $locked->data_hash,
                'latest_amount_minor' => $locked->amount_minor,
            ])->save();

            $latest = $deferred->first();

            if (! $latest instanceof RawRecord) {
                return null;
            }

            // The draft was built from this data (or the hire still holds it): the source changed
            // and changed back, so there is nothing to apply and nothing to flag.
            $builtFrom = $locked->invoice->data_hash ?? $locked->data_hash;
            if ($this->preview->dataHash($latest) === $builtFrom) {
                $this->deferredRecords->close($locked, RawRecordStatus::Duplicate, RawRecordReason::Reverted);

                return [null, []];
            }

            $latest->fill(['status' => RawRecordStatus::Pending])->save();
            ImportBatch::query()->whereKey($latest->import_batch_id)->decrement('deferred_count');

            return [$latest, $deferred->slice(1)->pluck('id')->map(fn ($id): int => (int) $id)->values()->all()];
        });

        if ($claimed === null) {
            return null;
        }

        [$latest, $olderIds] = $claimed;

        if (! $latest instanceof RawRecord) {
            return RawRecordStatus::Duplicate;
        }
        $status = $this->processor->process($latest->id) ?? RawRecordStatus::Pending;

        DB::transaction(function () use ($olderIds, $status): void {
            foreach (RawRecord::query()->whereIn('id', $olderIds)->where('status', RawRecordStatus::Deferred)->lockForUpdate()->get() as $older) {
                $older->fill(['status' => $status, 'reason_code' => RawRecordReason::Superseded])->save();

                $counter = $status->batchCounter();
                $increments = $counter === null ? [] : [$counter => 1];
                ImportBatch::query()->whereKey($older->import_batch_id)->decrement('deferred_count');

                if ($increments !== []) {
                    ImportBatch::query()->whereKey($older->import_batch_id)->incrementEach($increments);
                }
            }
        });

        return $status;
    }
}
