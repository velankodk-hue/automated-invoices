<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

use App\Enums\AgreementStatus;
use Carbon\CarbonImmutable;

/**
 * The system's state at one moment, from our own database, cache and queues only (no
 * e-conomic call): for the dashboard's system health and GET /health.
 */
final readonly class SystemHealth
{
    /**
     * @param  list<QueueStatus>  $queues
     */
    public function __construct(
        public bool $databaseOk,
        public bool $cacheOk,
        public array $queues,
        public int $failedJobs,
        public int $failedJobsLast24h,
        public ?int $schedulerAgeSeconds,
        public bool $schedulerStale,
        /** Null when no e-conomic agreement was ever connected. */
        public ?AgreementStatus $economicStatus,
        public ?CarbonImmutable $economicLastTestedAt,
        public CarbonImmutable $checkedAt,
    ) {}

    public function queuesHealthy(): bool
    {
        foreach ($this->queues as $queue) {
            if (! $queue->isHealthy()) {
                return false;
            }
        }

        return true;
    }

    public function economicOk(): bool
    {
        return $this->economicStatus === AgreementStatus::Connected;
    }

    /** Everything an uptime monitor should page about. */
    public function isHealthy(): bool
    {
        return $this->databaseOk
            && $this->cacheOk
            && $this->queuesHealthy()
            && ! $this->schedulerStale
            && $this->economicStatus !== AgreementStatus::Invalid
            && $this->economicStatus !== AgreementStatus::Revoked;
    }

    /**
     * For GET /health: statuses and ages only, nothing secret (no agreement number, token,
     * error text or host name).
     *
     * @return array{status: string, checked_at: string, checks: array<string, array<string, bool|int|string|null>>}
     */
    public function toPublicArray(): array
    {
        $checks = [
            'database' => ['status' => $this->databaseOk ? 'ok' : 'fail'],
            'cache' => ['status' => $this->cacheOk ? 'ok' : 'fail'],
            'scheduler' => [
                'status' => $this->schedulerStale ? 'fail' : 'ok',
                'last_heartbeat_seconds_ago' => $this->schedulerAgeSeconds,
            ],
            'failed_jobs' => [
                'status' => $this->failedJobsLast24h > 0 ? 'warn' : 'ok',
                'last_24_hours' => $this->failedJobsLast24h,
            ],
            'economic' => [
                'status' => match ($this->economicStatus) {
                    AgreementStatus::Connected => 'ok',
                    null => 'warn',
                    default => 'fail',
                },
                'connection' => $this->economicStatus->value ?? 'not_configured',
            ],
        ];

        foreach ($this->queues as $queue) {
            $checks['queue_'.$queue->name] = [
                'status' => $queue->isHealthy() ? 'ok' : 'fail',
                'pending' => $queue->pending,
                'oldest_pending_seconds' => $queue->oldestPendingSeconds,
                'worker_heartbeat_seconds_ago' => $queue->heartbeatAgeSeconds,
            ];
        }

        $statuses = array_column($checks, 'status');

        return [
            'status' => in_array('fail', $statuses, true) ? 'fail' : (in_array('warn', $statuses, true) ? 'warn' : 'ok'),
            'checked_at' => $this->checkedAt->toIso8601String(),
            'checks' => $checks,
        ];
    }
}
