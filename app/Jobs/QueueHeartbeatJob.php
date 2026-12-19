<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TaskKey;
use App\Support\Operations\TaskRuns;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Queued every minute on each queue by the scheduler. When it runs, a worker is taking jobs
 * from that queue; the health endpoint and the dashboard read its age. Unique per queue, so a
 * queue without a worker holds one heartbeat, not one per minute.
 */
#[Tries(1)]
#[Timeout(10)]
#[UniqueFor(600)]
final class QueueHeartbeatJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $queueName)
    {
        $this->onQueue($queueName);
    }

    public function uniqueId(): string
    {
        return $this->queueName;
    }

    public function handle(): void
    {
        TaskRuns::record(TaskKey::queueHeartbeat($this->queueName));
    }
}
