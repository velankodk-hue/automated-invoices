<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ApiService;
use App\Models\ApiLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApiLog>
 */
final class ApiLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service' => ApiService::Economic,
            'method' => 'GET',
            'endpoint' => '/self',
            'status_code' => 200,
            'duration_ms' => fake()->numberBetween(50, 900),
            'correlation_id' => fake()->uuid(),
        ];
    }
}
