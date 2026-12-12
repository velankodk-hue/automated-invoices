<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * A currency enabled in the agreement (GET /currencies).
 */
final readonly class CurrencyData
{
    public function __construct(
        public string $code,
        public string $name,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            code: $fields->string('code'),
            name: $fields->nullableString('name') ?? $fields->string('code'),
        );
    }
}
