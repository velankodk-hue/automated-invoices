<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The last run of one background task (TaskKey), written by TaskRuns.
 *
 * @property int $id
 * @property TaskKey $key
 * @property CarbonImmutable|null $last_started_at
 * @property CarbonImmutable|null $last_finished_at
 * @property TaskRunStatus|null $last_status
 * @property array<string, int|string|bool|null>|null $last_result
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'last_started_at', 'last_finished_at', 'last_status', 'last_result'])]
final class TaskRun extends Model
{
    use StoresMicroseconds;

    /**
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'last_started_at' => null,
        'last_finished_at' => null,
        'last_status' => null,
        'last_result' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'key' => TaskKey::class,
            'last_started_at' => 'immutable_datetime',
            'last_finished_at' => 'immutable_datetime',
            'last_status' => TaskRunStatus::class,
            'last_result' => 'array',
        ];
    }
}
