<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use Carbon\CarbonImmutable;

/**
 * A draft invoice to create (POST /invoices/drafts). e-conomic calculates the due date
 * and the totals. reference goes to references.other, where findByReference() finds it; the
 * heading to notes.heading. The recipient's address parts are left out when empty.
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
        public ?string $heading = null,
        public ?string $recipientAddress = null,
        public ?string $recipientZip = null,
        public ?string $recipientCity = null,
        public ?string $recipientCountry = null,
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
            'recipient' => array_filter([
                'name' => $this->recipientName,
                'address' => $this->recipientAddress,
                'zip' => $this->recipientZip,
                'city' => $this->recipientCity,
                'country' => $this->recipientCountry,
                'vatZone' => ['vatZoneNumber' => $this->vatZoneNumber],
            ], static fn (mixed $value): bool => $value !== null),
            'paymentTerms' => ['paymentTermsNumber' => $this->paymentTermsNumber],
            'layout' => ['layoutNumber' => $this->layoutNumber],
            'notes' => $this->heading === null ? null : ['heading' => $this->heading],
            'references' => $this->reference === null ? null : ['other' => $this->reference],
            'lines' => array_map(fn (DraftInvoiceLineData $line): array => $line->toPayload($this->currency), $this->lines),
        ], static fn (mixed $value): bool => $value !== null);
    }
}
