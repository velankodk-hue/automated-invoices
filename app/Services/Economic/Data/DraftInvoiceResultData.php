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
        /**
         * Only a draft's own GET carries lines; lists don't (empty then).
         *
         * @var list<array{product: string, quantity: string, unitNetPriceMinor: int}>
         */
        public array $lines = [],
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
            lines: self::lines($fields, $currency),
        );
    }

    /**
     * @return list<array{product: string, quantity: string, unitNetPriceMinor: int}>
     */
    private static function lines(Fields $fields, string $currency): array
    {
        $lines = $fields->data['lines'] ?? [];

        if (! is_array($lines)) {
            return [];
        }

        $result = [];

        foreach (array_values(array_filter($lines, is_array(...))) as $line) {
            $line = new Fields($line);
            $result[] = [
                'product' => $line->nullableString('product.productNumber') ?? '',
                // Quantities carry no currency; two decimals, as stored on invoice_lines.
                'quantity' => number_format((float) $line->decimal('quantity'), 2, '.', ''),
                'unitNetPriceMinor' => Money::toMinor($line->decimal('unitNetPrice'), $currency),
            ];
        }

        return $result;
    }
}
