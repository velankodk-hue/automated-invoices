<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceLineKind;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InvoiceLine>
 */
final class InvoiceLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'line_number' => 1,
            'kind' => InvoiceLineKind::Item,
            'product_number' => '1008',
            'description' => 'Transfer H1699',
            'quantity' => '1.00',
            'unit_net_price_minor' => 42_500,
            'total_net_minor' => 42_500,
        ];
    }

    public function merchantCharge(int $totalNetMinor = 1_700): static
    {
        return $this->state([
            'line_number' => 2,
            'kind' => InvoiceLineKind::MerchantCharge,
            'product_number' => '1007',
            'description' => 'Merchant service charge 4%',
            'unit_net_price_minor' => $totalNetMinor,
            'total_net_minor' => $totalNetMinor,
        ]);
    }
}
