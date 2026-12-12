<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use Carbon\CarbonImmutable;

/**
 * A draft invoice to create (POST /invoices/drafts). e-conomic calculates the due date
 * and the totals. reference goes to references.other, where findByReference() finds it.
 */
final readonly class DraftInvoiceData
{
    /**
     * @param  list<DraftInvoiceLineData>  $lines
     */
    public function __construct(
        public CarbonImmutable $date,
        public string $currency,
        public int $customerNumber,
        public string $recipientName,
        public int $vatZoneNumber,
        public int $paymentTermsNumber,
        public int $layoutNumber,
        public array $lines,
        public ?string $reference = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return array_filter([
            'date' => $this->date->toDateString(),
            'currency' => $this->currency,
            'customer' => ['customerNumber' => $this->customerNumber],
            'recipient' => ['name' => $this->recipientName, 'vatZone' => ['vatZoneNumber' => $this->vatZoneNumber]],
            'paymentTerms' => ['paymentTermsNumber' => $this->paymentTermsNumber],
            'layout' => ['layoutNumber' => $this->layoutNumber],
            'references' => $this->reference === null ? null : ['other' => $this->reference],
            'lines' => array_map(fn (DraftInvoiceLineData $line): array => $line->toPayload($this->currency), $this->lines),
        ], static fn (mixed $value): bool => $value !== null);
    }
}
