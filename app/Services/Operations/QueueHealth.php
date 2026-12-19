<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\TaskKey;
use App\Models\TaskRun;
use App\Services\Operations\Data\QueueStatus;
use App\Support\Operations\TaskRuns;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Reads the queues' state without running anything: pending jobs, the oldest pending job's age
 * (database driver locally, Redis in production) and the failed_jobs table.
 */
final readonly class QueueHealth
{
    public function __construct(private QueueFactory $queues) {}

    /**
     * @return list<QueueStatus>
     */
    public function queues(): array
    {
        $stuckAfter = (int) config('operations.queue_stuck_minutes') * 60;
        $staleAfter = (int) config('operations.queue_heartbeat_stale_minutes') * 60;
        $connection = $this->queues->connection();
        $now = CarbonImmutable::now()->getTimestamp();
        $schedulerRunning = TaskRuns::find(TaskKey::Scheduler) instanceof TaskRun;
        $statuses = [];

        /** @var list<string> $names */
        $names = config('operations.queues');

        foreach ($names as $name) {
            $oldest = $connection->creationTimeOfOldestPendingJob($name);
            $oldestAge = is_numeric($oldest) ? max(0, $now - (int) $oldest) : null;
            $heartbeat = TaskRuns::ageInSeconds(TaskKey::queueHeartbeat($name));

            $statuses[] = new QueueStatus(
                name: $name,
                pending: (int) $connection->pendingSize($name),
                oldestPendingSeconds: $oldestAge,
                heartbeatAgeSeconds: $heartbeat,
                stuck: $oldestAge !== null && $oldestAge > $stuckAfter,
                // Never beaten: stale once the scheduler is dispatching heartbeats (no worker has
                // ever run one); before that, the scheduler check reports the problem.
                heartbeatStale: $heartbeat === null ? $schedulerRunning : $heartbeat > $staleAfter,
            );
        }

        return $statuses;
    }

    public function failedTotal(): int
    {
        return $this->failedJobs()->count();
    }

    public function failedSince(CarbonImmutable $since): int
    {
        return $this->failedJobs()->where('failed_at', '>=', $since)->count();
    }

    public function latestFailureAt(): ?CarbonImmutable
    {
        $value = $this->failedJobs()->max('failed_at');

        return is_string($value) ? Date::parse($value)->toImmutable() : null;
    }

    private function failedJobs(): Builder
    {
        $database = config('queue.failed.database');

        return DB::connection(is_string($database) ? $database : null)->table((string) config('queue.failed.table', 'failed_jobs'));
    }
}
