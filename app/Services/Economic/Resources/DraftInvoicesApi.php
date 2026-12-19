<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\DraftInvoiceData;
use App\Services\Economic\Data\DraftInvoiceResultData;
use App\Services\Economic\EconomicClient;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Support\EconomicFilter;
use Illuminate\Database\Eloquent\Model;

/**
 * Drafts are never cached.
 */
final readonly class DraftInvoicesApi
{
    public function __construct(private EconomicClient $client) {}

    /**
     * @param  Model|null  $loggable  linked from the api_logs row (e.g. the invoice)
     */
    public function create(DraftInvoiceData $draft, ?Model $loggable = null): DraftInvoiceResultData
    {
        return DraftInvoiceResultData::fromFields($this->client->post('/invoices/drafts', $draft->toPayload(), $loggable)->fields());
    }

    /**
     * Replaces a draft's header and lines (PUT /invoices/drafts/{n}, verified on the test
     * company 2026-12-16). Sent once: after a timeout or 5xx the outcome is unknown, and a
     * person checks the draft in e-conomic instead of the app repeating it.
     */
    public function update(int $draftInvoiceNumber, DraftInvoiceData $draft, ?Model $loggable = null): DraftInvoiceResultData
    {
        return DraftInvoiceResultData::fromFields($this->client->sendOnce()->put('/invoices/drafts/'.$draftInvoiceNumber, $draft->toPayload(), $loggable)->fields());
    }

    public function find(int $draftInvoiceNumber, ?Model $loggable = null): ?DraftInvoiceResultData
    {
        try {
            return DraftInvoiceResultData::fromFields($this->client->get('/invoices/drafts/'.$draftInvoiceNumber, [], $loggable)->fields());
        } catch (EconomicNotFoundException) {
            return null;
        }
    }

    /**
     * The draft whose references.other is $reference: after a timeout this tells whether
     * the POST went through, so a retry never creates a second draft.
     */
    public function findByReference(string $reference, ?Model $loggable = null): ?DraftInvoiceResultData
    {
        $drafts = $this->client->get('/invoices/drafts', ['filter' => EconomicFilter::eq('references.other', $reference)], $loggable)->collection();

        return $drafts === [] ? null : DraftInvoiceResultData::fromFields($drafts[0]);
    }

    /**
     * The draft's PDF as raw bytes.
     */
    public function pdf(int $draftInvoiceNumber, ?Model $loggable = null): string
    {
        return $this->client->binary('/invoices/drafts/'.$draftInvoiceNumber.'/pdf', $loggable);
    }
}
