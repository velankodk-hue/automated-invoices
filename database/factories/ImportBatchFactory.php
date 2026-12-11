<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ImportBatchStatus;
use App\Enums\SourceChannel;
use App\Models\ImportBatch;
use App\Models\Source;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportBatch>
 */
final class ImportBatchFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'channel' => SourceChannel::McpPush,
            'client_run_id' => fake()->uuid(),
            'status' => ImportBatchStatus::Processing,
            'window_start' => now()->subDays(14)->toDateString(),
            'window_end' => now()->toDateString(),
            'created_by' => User::factory(),
            'started_at' => now(),
        ];
    }

    public function completed(): static
    {
        return $this->state(['status' => ImportBatchStatus::Completed, 'batches_received' => 1, 'finished_at' => now()]);
    }
}
