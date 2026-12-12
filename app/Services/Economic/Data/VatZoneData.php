<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * A VAT zone (GET /vat-zones).
 */
final readonly class VatZoneData
{
    public function __construct(
        public int $number,
        public string $name,
        public bool $enabledForCustomer,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            number: $fields->int('vatZoneNumber'),
            name: $fields->string('name'),
            enabledForCustomer: $fields->bool('enabledForCustomer', true),
        );
    }
}
