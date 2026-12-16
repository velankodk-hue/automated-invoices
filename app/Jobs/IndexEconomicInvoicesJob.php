<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Duplicates\IndexEconomicInvoices;
use App\Actions\Duplicates\QueueDuplicateChecks;
use App\Models\EconomicAgreement;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Cache;

/**
 * One step of an index run (IndexEconomicInvoices::STEP invoices), queuing the next step
 * until the run is done; then the pending duplicate checks are queued. Steps keep each job
 * well inside the economic queue's timeout.
 */
#[Tries(3)]
#[Timeout(50)]
#[UniqueFor(900)]
final class IndexEconomicInvoicesJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('economic');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(IndexEconomicInvoices $indexInvoices, QueueDuplicateChecks $queueDuplicateChecks): void
    {
        $agreement = EconomicAgreement::current();

        if ($agreement?->isConnected() !== true) {
            return;
        }

        // One step at a time: a second chain (a check asking for a run) leaves it to this one.
        // The lock outlives the job's timeout, so a killed step frees it for the retry.
        $lock = Cache::lock('economic-invoice-index-step:'.$agreement->id, 60);

        if (! $lock->get()) {
            return;
        }

        try {
            $finished = $indexInvoices->handle($agreement);
        } finally {
            $lock->release();
        }

        if ($finished) {
            $queueDuplicateChecks->handle();

            return;
        }

        dispatch(new self);
    }
}
