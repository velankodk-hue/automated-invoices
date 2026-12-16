<?php

declare(strict_types=1);

namespace App\Actions\Duplicates;

use App\Blockers\BlockerEngine;
use App\Jobs\CheckDuplicateInvoiceJob;
use App\Models\BillableItem;
use App\Models\Source;

/**
 * Queues the duplicate check for hires inside their source's window that haven't had it: at
 * ingest (after the hire resolved), when an index run finishes, and every night for checks
 * that failed (e-conomic down).
 */
final readonly class QueueDuplicateChecks
{
    /**
     * @param  iterable<int>|null  $itemIds  null: every pending hire
     */
    public function handle(?iterable $itemIds = null): int
    {
        $sources = Source::query()->whereNotNull('duplicate_check_until')->get()->keyBy('id');

        if ($sources->isEmpty()) {
            return 0;
        }

        $query = BillableItem::query()
            ->whereIn('source_id', $sources->keys())
            ->whereNull('duplicate_checked_at')
            ->whereNotNull('trip_scope_resolved_at')
            ->whereIn('status', BlockerEngine::OPEN_STATUSES);

        if ($itemIds !== null) {
            $query->whereIn('id', array_values(array_map(intval(...), [...$itemIds])));
        }

        $queued = 0;

        foreach ($query->lazyById() as $item) {
            $source = $sources->get($item->source_id);

            if ($source instanceof Source && $source->coversDuplicateCheck($item)) {
                dispatch(new CheckDuplicateInvoiceJob($item->id));
                $queued++;
            }
        }

        return $queued;
    }
}
