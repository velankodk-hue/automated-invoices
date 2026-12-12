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

    public function find(int $draftInvoiceNumber): ?DraftInvoiceResultData
    {
        try {
            return DraftInvoiceResultData::fromFields($this->client->get('/invoices/drafts/'.$draftInvoiceNumber)->fields());
        } catch (EconomicNotFoundException) {
            return null;
        }
    }

    /**
     * The draft whose references.other is $reference: after a timeout this tells whether
     * the POST went through, so a retry never creates a second draft.
     */
    public function findByReference(string $reference): ?DraftInvoiceResultData
    {
        $drafts = $this->client->get('/invoices/drafts', ['filter' => EconomicFilter::eq('references.other', $reference)])->collection();

        return $drafts === [] ? null : DraftInvoiceResultData::fromFields($drafts[0]);
    }

    /**
     * The draft's PDF as raw bytes.
     */
    public function pdf(int $draftInvoiceNumber): string
    {
        return $this->client->binary('/invoices/drafts/'.$draftInvoiceNumber.'/pdf');
    }
}
