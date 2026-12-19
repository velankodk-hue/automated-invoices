<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Enums\TaskKey;
use App\Support\Operations\TaskRuns;

/**
 * The scheduler's heartbeat (every minute) is older than scheduler_stale_minutes. A dead
 * scheduler can't run alerts:check itself: GET /health runs the check then (EvaluateAlerts),
 * and the next scheduled check after a restart sends the all clear.
 */
final class SchedulerNotRunningDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::SchedulerNotRunning;
    }

    public function detect(): array
    {
        $age = TaskRuns::ageInSeconds(TaskKey::Scheduler);

        if ($age !== null && $age <= (int) config('operations.scheduler_stale_minutes') * 60) {
            return [];
        }

        return [new AlertSubject('scheduler', ['minutes' => $age === null ? null : intdiv($age, 60)])];
    }
}
