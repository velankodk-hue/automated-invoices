<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProductStrategy;
use App\Enums\SourceChannel;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
final class SourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->lexify('src-????'),
            'name' => fake()->company(),
            'channel' => SourceChannel::McpPush,
            'transformer' => \App\Ingestion\Transformers\CdsTransformer::class,
            'default_currency' => 'EUR',
            'importable_statuses' => ['Hire Complete'],
            'import_window_days' => 14,
            'cut_over_date' => '2026-12-01',
            'product_strategy' => ProductStrategy::TripScope,
        ];
    }

    public function withoutCutOver(): static
    {
        return $this->state(['cut_over_date' => null]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
