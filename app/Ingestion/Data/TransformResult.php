<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use LogicException;

/**
 * Either the item or the field errors that kept the record from becoming one.
 */
final readonly class TransformResult
{
    /**
     * @param  list<FieldError>  $errors
     */
    private function __construct(
        public ?BillableItemData $item,
        public array $errors,
    ) {}

    public static function ok(BillableItemData $item): self
    {
        return new self($item, []);
    }

    /**
     * @param  list<FieldError>  $errors
     */
    public static function failed(array $errors): self
    {
        if ($errors === []) {
            throw new LogicException('A failed transform needs at least one error.');
        }

        return new self(null, $errors);
    }

    public function succeeded(): bool
    {
        return $this->item instanceof BillableItemData;
    }
}
