<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Duplicates\CheckDuplicateInvoice;
use App\Enums\ItemStatus;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Support\Monitoring\Scrubber;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The duplicate check for one hire. When the index isn't fresh it asks for an index run and
 * waits for it (released back to the queue); a check that keeps failing is picked up again by
 * the nightly duplicates:check.
 */
#[Tries(8)]
#[UniqueFor(600)]
final class CheckDuplicateInvoiceJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Seconds to wait for an index run before looking again. */
    public const int WAIT_FOR_INDEX = 60;

    public function __construct(public readonly int $itemId, public readonly bool $manual = false)
    {
        $this->onQueue('economic');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function uniqueId(): string
    {
        return $this->itemId.($this->manual ? ':manual' : '');
    }

    public function handle(CheckDuplicateInvoice $check): void
    {
        $item = BillableItem::query()->with('source')->find($this->itemId);
        $agreement = EconomicAgreement::current();

        if (! $item instanceof BillableItem || $agreement?->isConnected() !== true) {
            return;
        }

        if (in_array($item->status, [ItemStatus::CreatingDraft, ItemStatus::DraftCreated, ItemStatus::Excluded], true)) {
            return;
        }

        if (! $this->manual && ($item->duplicate_checked_at !== null || ! $item->source->coversDuplicateCheck($item))) {
            return;
        }

        if (! $check->handle($item, $agreement)) {
            dispatch(new IndexEconomicInvoicesJob);
            $this->release(self::WAIT_FOR_INDEX);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Duplicate check failed.', ['billable_item_id' => $this->itemId, 'error' => $exception instanceof Throwable ? Scrubber::throwableMessage($exception) : null]);
    }
}
