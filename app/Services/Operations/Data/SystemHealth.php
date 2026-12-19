<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

use App\Enums\AgreementStatus;
use Carbon\CarbonImmutable;

/**
 * The system's state at one moment, from our own database, cache and queues only (no
 * e-conomic call): for the dashboard's system health and GET /health.
 *
 * @phpstan-import-type QueueArray from QueueStatus
 *
 * @phpstan-type HealthArray array{databaseOk: bool, cacheOk: bool, queues: list<QueueArray>, failedJobs: int, failedJobsLast24h: int, schedulerAgeSeconds: int|null, schedulerStale: bool, economicStatus: string|null, economicLastTestedAt: string|null, checkedAt: string}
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

    /**
     * For the cache, which stores no objects (cache.serializable_classes).
     *
     * @return HealthArray
     */
    public function toArray(): array
    {
        return [
            'databaseOk' => $this->databaseOk,
            'cacheOk' => $this->cacheOk,
            'queues' => array_map(static fn (QueueStatus $queue): array => $queue->toArray(), $this->queues),
            'failedJobs' => $this->failedJobs,
            'failedJobsLast24h' => $this->failedJobsLast24h,
            'schedulerAgeSeconds' => $this->schedulerAgeSeconds,
            'schedulerStale' => $this->schedulerStale,
            'economicStatus' => $this->economicStatus?->value,
            'economicLastTestedAt' => $this->economicLastTestedAt?->format(DATE_RFC3339_EXTENDED),
            'checkedAt' => $this->checkedAt->format(DATE_RFC3339_EXTENDED),
        ];
    }

    /**
     * @param  HealthArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            databaseOk: $data['databaseOk'],
            cacheOk: $data['cacheOk'],
            queues: array_map(QueueStatus::fromArray(...), $data['queues']),
            failedJobs: $data['failedJobs'],
            failedJobsLast24h: $data['failedJobsLast24h'],
            schedulerAgeSeconds: $data['schedulerAgeSeconds'],
            schedulerStale: $data['schedulerStale'],
            economicStatus: $data['economicStatus'] === null ? null : AgreementStatus::from($data['economicStatus']),
            economicLastTestedAt: $data['economicLastTestedAt'] === null ? null : CarbonImmutable::parse($data['economicLastTestedAt']),
            checkedAt: CarbonImmutable::parse($data['checkedAt']),
        );
    }

    public function queuesHealthy(): bool
    {
        return array_all($this->queues, fn (QueueStatus $queue): bool => $queue->isHealthy());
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
