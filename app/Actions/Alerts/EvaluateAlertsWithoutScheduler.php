<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Services\Operations\Data\SystemHealth;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A dead scheduler can't run alerts:check, so GET /health (polled by the uptime monitor) runs
 * the check itself while the scheduler's heartbeat is stale: synchronously, never through the
 * queue, and at most once per 5 minutes (a lock that is left to expire).
 */
final readonly class EvaluateAlertsWithoutScheduler
{
    public const int EVERY_SECONDS = 300;

    public function __construct(private EvaluateAlerts $evaluate) {}

    public function handle(SystemHealth $health): bool
    {
        if (! $health->schedulerStale || ! $health->databaseOk) {
            return false;
        }

        try {
            // At most every 5 minutes: the lock is left to expire.
            if (! Cache::lock('alerts:without-scheduler', self::EVERY_SECONDS)->get()) {
                return false;
            }

            return $this->evaluate->handle() !== null;
        } catch (Throwable $exception) {
            // The health report must still answer (a cache outage shows there as "cache: fail").
            report($exception);

            return false;
        }
    }
}
