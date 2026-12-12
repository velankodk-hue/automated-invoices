<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * A product (GET /products). Product numbers are strings in e-conomic ("1002").
 */
final readonly class ProductData
{
    public function __construct(
        public string $productNumber,
        public string $name,
        public bool $barred,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            productNumber: $fields->string('productNumber'),
            name: $fields->string('name'),
            barred: $fields->bool('barred'),
        );
    }
}
