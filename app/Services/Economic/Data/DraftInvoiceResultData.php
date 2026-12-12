<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * A draft invoice as e-conomic stored it, totals in minor units of its currency.
 */
final readonly class DraftInvoiceResultData
{
    public function __construct(
        public int $draftInvoiceNumber,
        public string $currency,
        public int $netAmountMinor,
        public int $vatAmountMinor,
        public int $grossAmountMinor,
        public ?CarbonImmutable $dueDate,
        public ?int $customerNumber,
        public ?int $layoutNumber,
        public ?string $reference,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        $currency = $fields->string('currency');
        $dueDate = $fields->nullableString('dueDate');

        return new self(
            draftInvoiceNumber: $fields->int('draftInvoiceNumber'),
            currency: $currency,
            netAmountMinor: Money::toMinor($fields->decimal('netAmount'), $currency),
            vatAmountMinor: Money::toMinor($fields->decimal('vatAmount'), $currency),
            grossAmountMinor: Money::toMinor($fields->decimal('grossAmount'), $currency),
            dueDate: $dueDate === null ? null : CarbonImmutable::parse($dueDate, 'UTC')->startOfDay(),
            customerNumber: $fields->nullableInt('customer.customerNumber'),
            layoutNumber: $fields->nullableInt('layout.layoutNumber'),
            reference: $fields->nullableString('references.other'),
        );
    }
}
