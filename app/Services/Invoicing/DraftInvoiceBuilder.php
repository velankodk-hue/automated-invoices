<?php

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Enums\ConfigSource;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\DraftInvoiceData;
use App\Services\Economic\Data\DraftInvoiceLineData;
use App\Services\Geo\CountryNames;
use App\Services\Invoicing\Data\DraftLine;
use App\Services\Invoicing\Data\DraftLines;
use App\Services\Invoicing\Data\PostalAddress;
use App\Settings\InvoicingSettings;
use App\Support\TextNormalizer;
use Carbon\CarbonImmutable;

/**
 * The invoice snapshot: what the draft is built from, stored before anything is sent, and the
 * e-conomic request made from it. The request is built only from the snapshot, so the draft
 * always holds exactly what the invoice row (and the sheet) shows.
 */
final readonly class DraftInvoiceBuilder
{
    public function __construct(private InvoicingSettings $settings) {}

    /**
     * Fills the snapshot from the hire, its customer link and the invoicing defaults. Payment
     * terms, layout and VAT zone start as the defaults; applyCustomer() replaces them with the
     * customer's own once e-conomic answered. Not saved.
     */
    public function snapshot(Invoice $invoice, BillableItem $item, EconomicAgreement $agreement, CustomerMapping $mapping, DraftLines $lines): void
    {
        $isAdhoc = $item->sourceClient->is_adhoc;
        $address = $isAdhoc ? $item->recipientAddress() : new PostalAddress;

        $invoice->fill([
            'billable_item_id' => $item->id,
            'economic_agreement_id' => $agreement->id,
            'economic_customer_number' => $mapping->economic_customer_number,
            'customer_name' => $mapping->economic_customer_name,
            'reference' => $item->source->invoiceReference($item->external_ref),
            'data_hash' => $item->data_hash,
            // The day it is created, in the display time zone; e-conomic computes the due date.
            'invoice_date' => CarbonImmutable::now((string) config('app.display_timezone'))->toDateString(),
            'due_date' => null,
            'currency' => $lines->currency,
            'heading' => HeadingTemplate::forItem($this->settings->heading_template, $item, (string) config('app.display_timezone')),
            'payment_terms_number' => (int) $this->settings->default_payment_terms_number,
            'payment_terms_source' => ConfigSource::Default,
            'layout_number' => (int) $this->settings->default_layout_number,
            'layout_source' => ConfigSource::Default,
            'vat_zone_number' => (int) $this->settings->default_vat_zone_number,
            'vat_zone_source' => ConfigSource::Default,
            'recipient_name' => $isAdhoc ? (string) $item->recipient_name : $mapping->economic_customer_name,
            ...$address->toColumns(),
            'net_minor' => 0,
            'vat_minor' => 0,
            'gross_minor' => 0,
            'expected_net_minor' => $lines->totalMinor(),
            'total_mismatch_at' => null,
            'vat_unexpected_at' => null,
            'economic_draft_number' => null,
            'last_error' => null,
            'last_error_key' => null,
            'last_error_params' => null,
        ]);
    }

    /**
     * Replaces the invoice's lines with the built lines. The invoice must be saved.
     */
    public function replaceLines(Invoice $invoice, DraftLines $lines): void
    {
        $invoice->lines()->delete();

        foreach ($lines->lines as $index => $line) {
            $invoice->lines()->create([
                'line_number' => $index + 1,
                'kind' => $line->kind,
                'product_number' => $line->productNumber,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_net_price_minor' => $line->unitNetPriceMinor,
                'discount_bps' => 0,
                'total_net_minor' => $line->totalMinor(),
            ]);
        }
    }

    /**
     * The customer's own payment terms, layout and VAT zone (the VAT zone belongs to the
     * customer), each falling back to the default, and for a linked customer its name and
     * address as the recipient. An ad hoc hire keeps the recipient staff entered. Not saved.
     */
    public function applyCustomer(Invoice $invoice, BillableItem $item, CustomerData $customer): void
    {
        $pick = static fn (?int $own, int $default): array => $own !== null
            ? [$own, ConfigSource::Customer]
            : [$default, ConfigSource::Default];

        [$terms, $termsSource] = $pick($customer->paymentTermsNumber, (int) $this->settings->default_payment_terms_number);
        [$layout, $layoutSource] = $pick($customer->layoutNumber, (int) $this->settings->default_layout_number);
        [$vatZone, $vatZoneSource] = $pick($customer->vatZoneNumber, (int) $this->settings->default_vat_zone_number);

        $invoice->fill([
            'customer_name' => $customer->name,
            'payment_terms_number' => $terms,
            'payment_terms_source' => $termsSource,
            'layout_number' => $layout,
            'layout_source' => $layoutSource,
            'vat_zone_number' => $vatZone,
            'vat_zone_source' => $vatZoneSource,
        ]);

        if ($item->sourceClient->is_adhoc) {
            return;
        }

        $country = $customer->country === null ? null : CountryNames::codeFor(TextNormalizer::normalize($customer->country));

        $invoice->fill([
            'recipient_name' => mb_substr($customer->name, 0, 250),
            ...PostalAddress::of(
                $customer->address === null ? null : mb_substr($customer->address, 0, PostalAddress::MAX_STREET),
                $customer->zip === null ? null : mb_substr($customer->zip, 0, PostalAddress::MAX_ZIP),
                $customer->city === null ? null : mb_substr($customer->city, 0, PostalAddress::MAX_CITY),
                $country,
            )->toColumns(),
        ]);
    }

    /**
     * The e-conomic request, made only from the snapshot and its stored lines (or the given
     * lines, when a draft is updated before the new lines are stored).
     */
    public function payload(Invoice $invoice, ?DraftLines $lines = null): DraftInvoiceData
    {
        $address = $invoice->recipientAddress();
        $lineData = $lines instanceof DraftLines
            ? array_map(static fn (DraftLine $line): DraftInvoiceLineData => new DraftInvoiceLineData($line->productNumber, $line->description, $line->unitNetPriceMinor, $line->quantity), $lines->lines)
            : $invoice->lines()->orderBy('line_number')->get()->map(static fn (InvoiceLine $line): DraftInvoiceLineData => new DraftInvoiceLineData(
                $line->product_number,
                $line->description,
                $line->unit_net_price_minor,
                (int) $line->quantity,
            ))->values()->all();

        return new DraftInvoiceData(
            date: $invoice->invoice_date,
            currency: $invoice->currency,
            customerNumber: $invoice->economic_customer_number,
            recipientName: $invoice->recipient_name,
            vatZoneNumber: $invoice->vat_zone_number,
            paymentTermsNumber: $invoice->payment_terms_number,
            layoutNumber: $invoice->layout_number,
            lines: array_values($lineData),
            reference: $invoice->reference,
            heading: $invoice->heading,
            recipientAddress: $address->street,
            recipientZip: $address->zip,
            recipientCity: $address->city,
            // e-conomic's recipient country is free text: the English name.
            recipientCountry: $address->countryName('en'),
        );
    }
}
