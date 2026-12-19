<?php

declare(strict_types=1);

namespace App\Actions\Operations;

use App\Enums\AuditEvent;
use App\Enums\TaskKey;
use App\Models\EconomicAgreement;
use App\Services\Operations\Data\SystemHealth;
use App\Services\Operations\QueueHealth;
use App\Support\Operations\TaskRuns;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Throwable;

/**
 * Reads the system's health from our own database, cache and queues; never calls e-conomic
 * (the connection's state is the one its last call or test left). Cached briefly, because the
 * dashboard and the uptime monitor both ask often.
 */
final readonly class CheckSystemHealth
{
    private const string CACHE_KEY = 'operations:system-health';

    public function __construct(private QueueHealth $queueHealth) {}

    public function handle(bool $fresh = false): SystemHealth
    {
        if ($fresh) {
            return $this->check();
        }

        try {
            // Cached as an array: the cache stores no objects (cache.serializable_classes).
            return SystemHealth::fromArray(Cache::remember(self::CACHE_KEY, (int) config('operations.health_cache_seconds'), fn (): array => $this->check()->toArray()));
        } catch (Throwable) {
            // A broken cache must not hide the rest of the report: the check below reports it.
            return $this->check();
        }
    }

    private function check(): SystemHealth
    {
        $databaseOk = $this->databaseOk();
        $schedulerAge = $databaseOk ? TaskRuns::ageInSeconds(TaskKey::Scheduler) : null;
        $agreement = $databaseOk ? EconomicAgreement::current() : null;

        return new SystemHealth(
            databaseOk: $databaseOk,
            cacheOk: $this->cacheOk(),
            queues: $databaseOk ? $this->queueHealth->queues() : [],
            failedJobs: $databaseOk ? $this->queueHealth->failedTotal() : 0,
            failedJobsLast24h: $databaseOk ? $this->queueHealth->failedSince(CarbonImmutable::now()->subDay()) : 0,
            schedulerAgeSeconds: $schedulerAge,
            // Never beaten counts as not running: the scheduler writes its heartbeat every minute.
            schedulerStale: $schedulerAge === null || $schedulerAge > (int) config('operations.scheduler_stale_minutes') * 60,
            economicStatus: $agreement?->status,
            economicLastTestedAt: $databaseOk ? $this->lastConnectionTest() : null,
            checkedAt: CarbonImmutable::now(),
        );
    }

    private function databaseOk(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function cacheOk(): bool
    {
        try {
            $value = (string) CarbonImmutable::now()->getTimestamp();
            Cache::put('operations:cache-probe', $value, 60);

            return Cache::get('operations:cache-probe') === $value;
        } catch (Throwable) {
            return false;
        }
    }

    private function lastConnectionTest(): ?CarbonImmutable
    {
        $at = Activity::query()->where('event', AuditEvent::EconomicConnectionTested->value)->max('created_at');

        return is_string($at) ? Date::parse($at)->toImmutable() : null;
    }
}
