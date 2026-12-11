<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Source;
use App\Models\SourceClient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceClient>
 */
final class SourceClientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'external_code' => fake()->unique()->bothify('CL###??'),
            'name' => fake()->company(),
            'email' => fake()->companyEmail(),
            'phone' => fake()->phoneNumber(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }

    public function adhoc(): static
    {
        return $this->state(['external_code' => 'ADHOC', 'name' => 'Ad hoc', 'email' => null, 'is_adhoc' => true]);
    }

    public function excluded(): static
    {
        return $this->state(['is_excluded' => true]);
    }

    public function paysByLink(): static
    {
        return $this->state(['may_pay_by_link' => true]);
    }
}
