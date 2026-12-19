<?php

declare(strict_types=1);

namespace App\Support\Operations;

use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Models\TaskRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Records and reads the last run of background tasks (task_runs). One row per task, so a
 * heartbeat every minute is one upsert, never a growing table.
 */
final class TaskRuns
{
    /**
     * @param  array<string, int|string|bool|null>  $result  counts and short facts only, never personal data
     */
    public static function record(TaskKey $key, TaskRunStatus $status = TaskRunStatus::Succeeded, array $result = [], ?CarbonImmutable $startedAt = null): void
    {
        $now = CarbonImmutable::now();

        TaskRun::query()->upsert([[
            'key' => $key->value,
            'last_started_at' => ($startedAt ?? $now)->format('Y-m-d H:i:s.u'),
            'last_finished_at' => $now->format('Y-m-d H:i:s.u'),
            'last_status' => $status->value,
            'last_result' => json_encode($result, JSON_THROW_ON_ERROR),
            'created_at' => $now->format('Y-m-d H:i:s.u'),
            'updated_at' => $now->format('Y-m-d H:i:s.u'),
        ]], ['key'], ['last_started_at', 'last_finished_at', 'last_status', 'last_result', 'updated_at']);
    }

    public static function find(TaskKey $key): ?TaskRun
    {
        return TaskRun::query()->where('key', $key->value)->first();
    }

    /**
     * @return Collection<string, TaskRun> keyed by TaskKey value
     */
    public static function all(): Collection
    {
        return TaskRun::query()->get()->keyBy(static fn (TaskRun $run): string => $run->key->value);
    }

    /** Seconds since the task last finished; null when it never ran. */
    public static function ageInSeconds(TaskKey $key): ?int
    {
        $finished = self::find($key)?->last_finished_at;

        return $finished === null ? null : (int) $finished->diffInSeconds(CarbonImmutable::now(), absolute: true);
    }
}
