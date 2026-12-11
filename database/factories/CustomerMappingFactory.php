<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MatchMethod;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerMapping>
 */
final class CustomerMappingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_client_id' => SourceClient::factory(),
            'economic_agreement_id' => EconomicAgreement::factory(),
            'economic_customer_number' => fake()->numberBetween(1000, 99_999),
            'economic_customer_name' => fake()->company(),
            'match_method' => MatchMethod::AdminSelected,
            'linked_by' => User::factory(),
            'linked_at' => now(),
        ];
    }

    public function invalidated(string $reason = 'Customer barred in e-conomic.'): static
    {
        return $this->state(['invalidated_at' => now(), 'invalidated_reason' => $reason]);
    }
}
