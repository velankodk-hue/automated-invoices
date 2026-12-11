<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MerchantChargeDecision;
use App\Models\Source;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MerchantChargeDecision>
 */
final class MerchantChargeDecisionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'external_ref' => fake()->unique()->numerify('H#####'),
            'applies' => true,
            'rate_bps' => 400,
            'decided_by' => User::factory(),
            'decided_at' => now(),
        ];
    }

    public function declined(): static
    {
        return $this->state(['applies' => false]);
    }
}
