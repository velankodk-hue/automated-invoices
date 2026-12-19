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
}
