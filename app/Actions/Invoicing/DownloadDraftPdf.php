<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Enums\Permission;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Resources\DraftInvoicesApi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The draft's PDF, fetched from e-conomic when asked for (never stored), logged on the invoice.
 */
final readonly class DownloadDraftPdf
{
    public function __construct(private DraftInvoicesApi $drafts) {}

    /**
     * @throws AuthorizationException
     * @throws EconomicException
     */
    public function handle(User $actor, Invoice $invoice): string
    {
        Gate::forUser($actor)->authorize(Permission::InvoicesView->value);

        if ($invoice->economic_draft_number === null) {
            throw new NotFoundHttpException(__('This invoice has no draft in e-conomic yet.'));
        }

        // The client talks to the current agreement only; the same draft number there is
        // another company's draft.
        if (EconomicAgreement::current()?->id !== $invoice->economic_agreement_id) {
            throw new ConflictHttpException(__('This draft belongs to an e-conomic agreement that is no longer connected.'));
        }

        return $this->drafts->pdf($invoice->economic_draft_number, $invoice);
    }
}
