<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * Payment terms (GET /payment-terms), e.g. 1 "Netto 8 dage".
 */
final readonly class PaymentTermsData
{
    public function __construct(
        public int $number,
        public string $name,
        public string $type,
        public ?int $daysOfCredit,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            number: $fields->int('paymentTermsNumber'),
            name: $fields->string('name'),
            type: $fields->string('paymentTermsType'),
            daysOfCredit: $fields->nullableInt('daysOfCredit'),
        );
    }
}
