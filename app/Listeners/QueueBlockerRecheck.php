<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EconomicConnectionChanged;
use App\Events\InvoicingSettingsUpdated;
use App\Events\MerchantChargeDecided;
use App\Events\SourceClientUpdated;
use App\Events\SourceUpdated;
use App\Jobs\RecheckBlockersJob;

/**
 * Fix once, unblock many (spec §1.4): a change re-checks every open hire it can affect, in the
 * queue. The hire on screen was already checked synchronously by the action.
 */
final class QueueBlockerRecheck
{
    public function handle(InvoicingSettingsUpdated|SourceUpdated|EconomicConnectionChanged|MerchantChargeDecided|SourceClientUpdated $event): void
    {
        $job = match (true) {
            $event instanceof SourceUpdated => RecheckBlockersJob::forSource($event->source->id),
            $event instanceof SourceClientUpdated => RecheckBlockersJob::forClient($event->client->id),
            $event instanceof MerchantChargeDecided => $event->decision->billable_item_id === null ? null : RecheckBlockersJob::forItems([$event->decision->billable_item_id]),
            default => RecheckBlockersJob::all(),
        };

        if ($job instanceof RecheckBlockersJob) {
            dispatch($job);
        }
    }
}
