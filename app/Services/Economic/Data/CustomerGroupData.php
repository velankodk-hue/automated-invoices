<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * A customer group (GET /customer-groups).
 */
final readonly class CustomerGroupData
{
    public function __construct(
        public int $number,
        public string $name,

    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            number: $fields->int('customerGroupNumber'),
            name: $fields->string('name'),

        );
    }
}
