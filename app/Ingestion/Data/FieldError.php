<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

/**
 * One problem with one field of a record; field is a dot path into the raw payload or
 * the canonical item (e.g. "hire.pickup_time_zone").
 */
final readonly class FieldError
{
    public function __construct(
        public string $field,
        public string $message,
    ) {}

    /**
     * @return array{field: string, message: string}
     */
    public function toArray(): array
    {
        return ['field' => $this->field, 'message' => $this->message];
    }
}
