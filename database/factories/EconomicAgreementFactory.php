<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AgreementStatus;
use App\Models\EconomicAgreement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EconomicAgreement>
 */
final class EconomicAgreementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'agreement_number' => fake()->unique()->numberBetween(100_000, 9_999_999),
            'grant_token' => fake()->sha256(),
            'status' => AgreementStatus::Connected,
            'verified_at' => now(),
        ];
    }

    public function invalid(): static
    {
        return $this->state(['status' => AgreementStatus::Invalid, 'last_error' => 'Grant token was rejected.']);
    }

    public function revoked(): static
    {
        return $this->state(['status' => AgreementStatus::Revoked, 'grant_token' => null]);
    }
}
