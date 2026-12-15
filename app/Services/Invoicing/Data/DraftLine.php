<?php

declare(strict_types=1);

namespace App\Services\Invoicing\Data;

use App\Enums\InvoiceLineKind;

/**
 * One line of the draft invoice, amounts in minor units.
 */
final readonly class DraftLine
{
    public function __construct(
        public InvoiceLineKind $kind,
        public string $productNumber,
        public string $description,
        public int $quantity,
        public int $unitNetPriceMinor,
    ) {}

    public function totalMinor(): int
    {
        return $this->quantity * $this->unitNetPriceMinor;
    }
}
