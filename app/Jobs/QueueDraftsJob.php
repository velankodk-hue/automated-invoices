<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ItemStatus;
use App\Models\BillableItem;
use App\Settings\InvoicingSettings;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Queues a draft job for every hire that is queued now: after the safety switch was turned on
 * (hires that waited meanwhile), and as the nightly safety net, which also picks up hires
 * stuck in creating_draft (a job lost with its worker) so they resume with findByReference.
 */
#[Tries(3)]
#[Timeout(60)]
#[UniqueFor(600)]
final class QueueDraftsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** A hire this long in creating_draft lost its job (a try never runs that long). */
    public const int STUCK_MINUTES = 30;

    public function __construct(public readonly bool $includeStuck = false)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return $this->includeStuck ? 'stuck' : 'queued';
    }

    public function handle(InvoicingSettings $settings): void
    {
        // Queued hires only while the switch is on; a stuck draft was started, so it resumes.
        $settings->refresh();
        $queued = $settings->auto_create_drafts;

        if (! $queued && ! $this->includeStuck) {
            return;
        }

        BillableItem::query()
            ->where(fn ($scope) => $scope
                ->when($queued, fn ($query) => $query->orWhere('status', ItemStatus::Queued))
                ->when($this->includeStuck, fn ($query) => $query->orWhere(fn ($stuck) => $stuck
                    ->where('status', ItemStatus::CreatingDraft)
                    ->where('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES)))))
            ->select(['id'])
            ->lazyById(500)
            // Unique per hire: one already waiting, running or backing off isn't queued again.
            ->each(static fn (BillableItem $item) => CreateDraftInvoiceJob::dispatch($item->id));
    }
}
