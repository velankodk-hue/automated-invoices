<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use App\Enums\RawRecordReason;

/**
 * Why a record did not become (or update) an item.
 */
final readonly class Rejection
{
    /**
     * @param  list<FieldError>  $errors
     */
    public function __construct(
        public RawRecordReason $reason,
        public array $errors,
    ) {}

    public static function single(RawRecordReason $reason, string $field, string $message): self
    {
        return new self($reason, [new FieldError($field, $message)]);
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function errorsArray(): array
    {
        return array_map(static fn (FieldError $error): array => $error->toArray(), $this->errors);
    }
}
