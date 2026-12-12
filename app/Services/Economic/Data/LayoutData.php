<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\Fields;

/**
 * An invoice layout (GET /layouts).
 */
final readonly class LayoutData
{
    public function __construct(
        public int $number,
        public string $name,
        public bool $deleted,
    ) {}

    public static function fromFields(Fields $fields): self
    {
        return new self(
            number: $fields->int('layoutNumber'),
            name: $fields->string('name'),
            deleted: $fields->bool('deleted'),
        );
    }
}
