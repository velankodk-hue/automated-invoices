<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RawRecordStatus;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use App\Support\PayloadHash;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RawRecord>
 */
final class RawRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ref = fake()->unique()->numerify('H#####');
        $payload = ['hire' => ['hire_ref' => $ref, 'hire_status' => 'Hire Complete']];

        return [
            'import_batch_id' => ImportBatch::factory(),
            'source_id' => fn (array $attributes): int => ImportBatch::query()->whereKey($attributes['import_batch_id'])->firstOrFail()->source_id,
            'external_ref' => $ref,
            'payload' => $payload,
            'payload_hash' => PayloadHash::of($payload),
            'status' => RawRecordStatus::Pending,
            'received_at' => now(),
        ];
    }
}
