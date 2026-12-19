<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AlertCondition;
use App\Models\Alert;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
final class AlertFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'condition' => AlertCondition::SchedulerNotRunning,
            'subject_key' => 'scheduler',
            'context' => [],
            'opened_at' => now(),
            'last_notified_at' => now(),
        ];
    }

    public function resolved(): static
    {
        return $this->state(['resolved_at' => now()]);
    }
}
