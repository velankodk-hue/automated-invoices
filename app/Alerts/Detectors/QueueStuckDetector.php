<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Services\Operations\QueueHealth;
use Carbon\CarbonImmutable;

/**
 * A queue whose oldest pending job waits longer than queue_stuck_minutes (no worker, or one
 * stuck), and failed jobs in the last 24 hours. A queue without a worker also trips the first:
 * its heartbeat job waits there.
 */
final readonly class QueueStuckDetector implements AlertDetector
{
    public function __construct(private QueueHealth $queueHealth) {}

    public function condition(): AlertCondition
    {
        return AlertCondition::QueueStuck;
    }

    public function detect(): array
    {
        $subjects = [];

        foreach ($this->queueHealth->queues() as $queue) {
            if ($queue->stuck) {
                $subjects[] = new AlertSubject('queue:'.$queue->name, [
                    'queue' => $queue->name,
                    'minutes' => intdiv((int) $queue->oldestPendingSeconds, 60),
                ]);
            }
        }

        $failed = $this->queueHealth->failedSince(CarbonImmutable::now()->subDay());

        if ($failed > 0) {
            $subjects[] = new AlertSubject('failed_jobs', ['count' => $failed]);
        }

        return $subjects;
    }
}
