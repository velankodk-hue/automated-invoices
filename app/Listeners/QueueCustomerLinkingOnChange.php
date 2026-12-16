<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Customers\QueueCustomerLinking;
use App\Events\EconomicConnectionChanged;
use App\Events\InvoicingSettingsUpdated;
use App\Events\SourceClientUpdated;

/**
 * A client's flags changed: it may now need the ad hoc link, its removal or a lookup. The
 * invoicing defaults (ad hoc customer number) or the agreement changed: every ad hoc client is
 * linked again, on the current agreement.
 */
final readonly class QueueCustomerLinkingOnChange
{
    public function __construct(private QueueCustomerLinking $queueCustomerLinking) {}

    public function handle(SourceClientUpdated|InvoicingSettingsUpdated|EconomicConnectionChanged $event): void
    {
        if ($event instanceof SourceClientUpdated) {
            $this->queueCustomerLinking->handle([$event->client]);

            return;
        }

        $this->queueCustomerLinking->adhocClients();
    }
}
