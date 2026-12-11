<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
final class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'billable_item_id' => BillableItem::factory(),
            'economic_agreement_id' => EconomicAgreement::factory(),
            'economic_customer_number' => fake()->numberBetween(1000, 99_999),
            'status' => InvoiceStatus::Pending,
            'reference' => fake()->unique()->numerify('H#####'),
            'invoice_date' => now()->toDateString(),
            'currency' => 'EUR',
            'payment_terms_number' => 1,
            'vat_zone_number' => 1,
            'layout_number' => 1,
            'recipient_name' => fake()->company(),
            'net_minor' => 42_500,
            'vat_minor' => 0,
            'gross_minor' => 42_500,
        ];
    }

    public function draftCreated(?int $draftNumber = null): static
    {
        return $this->state([
            'status' => InvoiceStatus::DraftCreated,
            'economic_draft_number' => $draftNumber ?? fake()->unique()->numberBetween(1, 999_999),
            'attempts' => 1,
            'last_attempt_at' => now(),
            'draft_created_at' => now(),
        ]);
    }

    public function failed(string $error = 'e-conomic returned 500.'): static
    {
        return $this->state(['status' => InvoiceStatus::Failed, 'attempts' => 3, 'last_attempt_at' => now(), 'last_error' => $error]);
    }
}
