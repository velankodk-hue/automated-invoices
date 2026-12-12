<?php

declare(strict_types=1);

namespace App\Services\Economic\Data;

use App\Services\Economic\Support\EconomicAmount;

/**
 * One line of a draft invoice to create. The price is in minor units of the invoice currency.
 */
final readonly class DraftInvoiceLineData
{
    public function __construct(
        public string $productNumber,
        public string $description,
        public int $unitNetPriceMinor,
        public int $quantity = 1,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toPayload(string $currency): array
    {
        return [
            'product' => ['productNumber' => $this->productNumber],
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unitNetPrice' => EconomicAmount::fromMinor($this->unitNetPriceMinor, $currency),
        ];
    }
}
