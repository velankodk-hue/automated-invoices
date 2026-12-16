<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\IndexEconomicInvoicesJob;
use App\Services\Invoicing\EconomicInvoiceIndex;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Nightly: prunes the duplicate-check index once no source needs it, otherwise queues an index
 * run, which queues every pending duplicate check when it finishes (including checks that
 * failed while e-conomic was down).
 */
#[Signature('duplicates:check')]
#[Description('Update the e-conomic invoice index and queue pending duplicate checks')]
final class DuplicatesCheckCommand extends Command
{
    public function handle(EconomicInvoiceIndex $index): int
    {
        $deleted = $index->prune();

        if ($deleted > 0) {
            $this->info(sprintf('Pruned %d indexed invoices.', $deleted));
        }

        if (! $index->windowStart() instanceof \Carbon\CarbonImmutable) {
            $this->info('No source is inside its duplicate-check window.');

            return self::SUCCESS;
        }

        dispatch(new IndexEconomicInvoicesJob);
        $this->info('Index run queued; pending duplicate checks follow when it finishes.');

        return self::SUCCESS;
    }
}
