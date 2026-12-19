<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

/**
 * One queue's state for the dashboard, the health endpoint and the queue-stuck alert.
 *
 * @phpstan-type QueueArray array{name: string, pending: int, oldestPendingSeconds: int|null, heartbeatAgeSeconds: int|null, stuck: bool, heartbeatStale: bool}
 */
final readonly class QueueStatus
{
    public function __construct(
        public string $name,
        public int $pending,
        public ?int $oldestPendingSeconds,
        /** Seconds since a worker on this queue last ran the heartbeat job; null = never. */
        public ?int $heartbeatAgeSeconds,
        public bool $stuck,
        public bool $heartbeatStale,
    ) {}

    public function isHealthy(): bool
    {
        return ! $this->stuck && ! $this->heartbeatStale;
    }

    /**
     * @return QueueArray
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'pending' => $this->pending,
            'oldestPendingSeconds' => $this->oldestPendingSeconds,
            'heartbeatAgeSeconds' => $this->heartbeatAgeSeconds,
            'stuck' => $this->stuck,
            'heartbeatStale' => $this->heartbeatStale,
        ];
    }

    /**
     * @param  QueueArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
