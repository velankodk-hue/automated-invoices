<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

/**
 * The dashboard's tile counts (LoadDashboard).
 *
 * @phpstan-type CountsArray array{blocked: int, queued: int, creatingDraft: int, draftsCreatedToday: int, failed: int, changedAfterDraft: int, totalMismatch: int, unexpectedVat: int}
 */
final readonly class DashboardCounts
{
    public function __construct(
        public int $blocked,
        public int $queued,
        public int $creatingDraft,
        public int $draftsCreatedToday,
        public int $failed,
        public int $changedAfterDraft,
        public int $totalMismatch,
        public int $unexpectedVat,
    ) {}

    /**
     * @return CountsArray
     */
    public function toArray(): array
    {
        return [
            'blocked' => $this->blocked,
            'queued' => $this->queued,
            'creatingDraft' => $this->creatingDraft,
            'draftsCreatedToday' => $this->draftsCreatedToday,
            'failed' => $this->failed,
            'changedAfterDraft' => $this->changedAfterDraft,
            'totalMismatch' => $this->totalMismatch,
            'unexpectedVat' => $this->unexpectedVat,
        ];
    }

    /**
     * @param  CountsArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }
}
