<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ItemQueued;
use App\Jobs\CreateDraftInvoiceJob;
use App\Settings\InvoicingSettings;

/**
 * Zero blockers → the draft job (spec §1.3), but only while the safety switch is on; otherwise
 * the hire waits as "Queued (drafts paused)" until someone creates drafts by hand or turns
 * the switch on.
 */
final readonly class QueueDraftInvoice
{
    public function __construct(private InvoicingSettings $settings) {}

    public function handle(ItemQueued $event): void
    {
        $this->settings->refresh();

        if (! $this->settings->auto_create_drafts) {
            return;
        }

        CreateDraftInvoiceJob::dispatch($event->item->id);
    }
}
