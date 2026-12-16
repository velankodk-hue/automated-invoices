<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Enums\EconomicInvoiceKind;
use App\Services\Economic\Support\Fields;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * What the duplicate check needs of one e-conomic invoice (draft or booked): its numbers and
 * the texts a hire ref can appear in (the other reference, the heading and every line).
 */
final readonly class InvoiceTextData
{
    public function __construct(
        public EconomicInvoiceKind $kind,
        public int $number,
        public CarbonImmutable $date,
        public ?int $customerNumber,
        public ?string $customerName,
        public int $netAmountMinor,
        public string $currency,
        public string $searchText,
    ) {}

    public static function fromFields(EconomicInvoiceKind $kind, Fields $fields): self
    {
        $currency = strtoupper($fields->string('currency'));
        $texts = [
            $fields->nullableString('references.other'),
            $fields->nullableString('notes.heading'),
            $fields->nullableString('notes.textLine1'),
            $fields->nullableString('notes.textLine2'),
        ];

        $lines = data_get($fields->data, 'lines');

        foreach (is_array($lines) ? $lines : [] as $line) {
            $description = is_array($line) ? ($line['description'] ?? null) : null;
            $texts[] = is_string($description) ? $description : null;
        }

        return new self(
            kind: $kind,
            number: $fields->int(self::numberField($kind)),
            date: CarbonImmutable::parse($fields->string('date')),
            customerNumber: $fields->nullableInt('customer.customerNumber'),
            customerName: $fields->nullableString('recipient.name'),
            netAmountMinor: Money::toMinor($fields->decimal('netAmount'), $currency),
            currency: $currency,
            searchText: mb_strtoupper(implode("\n", array_filter($texts, static fn (?string $text): bool => $text !== null && trim($text) !== ''))),
        );
    }

    public static function numberField(EconomicInvoiceKind $kind): string
    {
        return match ($kind) {
            EconomicInvoiceKind::Draft => 'draftInvoiceNumber',
            EconomicInvoiceKind::Booked => 'bookedInvoiceNumber',
        };
    }
}
