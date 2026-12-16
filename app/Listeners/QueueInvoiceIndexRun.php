<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EconomicConnectionChanged;
use App\Events\SourceUpdated;
use App\Jobs\IndexEconomicInvoicesJob;
use App\Models\EconomicAgreement;
use App\Services\Invoicing\EconomicInvoiceIndex;

/**
 * A source's duplicate-check window or the agreement changed: an index run is queued (the
 * first one can take a while; its progress shows on the Imports screen), never run inside the
 * request.
 */
final readonly class QueueInvoiceIndexRun
{
    public function __construct(private EconomicInvoiceIndex $index) {}

    public function handle(SourceUpdated|EconomicConnectionChanged $event): void
    {
        // A token that just stopped working can't fetch anything.
        if ($event instanceof EconomicConnectionChanged && $event->reason === 'invalid') {
            return;
        }

        $agreement = EconomicAgreement::current();

        if ($agreement?->isConnected() === true && $this->index->windowStart() instanceof \Carbon\CarbonImmutable && ! $this->index->isFresh($agreement)) {
            dispatch(new IndexEconomicInvoicesJob);
        }
    }
}
