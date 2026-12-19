<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

use App\Enums\ImportBatchStatus;
use Carbon\CarbonImmutable;

/**
 * One active source's last import for the dashboard: when it ran, what its last finished
 * batch brought, and whether a run is overdue (missed_run_alert_hours).
 *
 * @phpstan-type SourceArray array{name: string, lastImportAt: string|null, nextExpectedAt: string|null, overdue: bool, batchUlid: string|null, batchStatus: string|null, received: int|null, accepted: int|null, rejected: int|null, checksumMatch: bool|null}
 */
final readonly class SourceImportStatus
{
    public function __construct(
        public string $name,
        public ?CarbonImmutable $lastImportAt,
        public ?CarbonImmutable $nextExpectedAt,
        public bool $overdue,
        public ?string $batchUlid,
        public ?ImportBatchStatus $batchStatus,
        public ?int $received,
        public ?int $accepted,
        public ?int $rejected,
        public ?bool $checksumMatch,
    ) {}

    /**
     * @return SourceArray
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'lastImportAt' => $this->lastImportAt?->format(DATE_RFC3339_EXTENDED),
            'nextExpectedAt' => $this->nextExpectedAt?->format(DATE_RFC3339_EXTENDED),
            'overdue' => $this->overdue,
            'batchUlid' => $this->batchUlid,
            'batchStatus' => $this->batchStatus?->value,
            'received' => $this->received,
            'accepted' => $this->accepted,
            'rejected' => $this->rejected,
            'checksumMatch' => $this->checksumMatch,
        ];
    }

    /**
     * @param  SourceArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'],
            lastImportAt: $data['lastImportAt'] === null ? null : CarbonImmutable::parse($data['lastImportAt']),
            nextExpectedAt: $data['nextExpectedAt'] === null ? null : CarbonImmutable::parse($data['nextExpectedAt']),
            overdue: $data['overdue'],
            batchUlid: $data['batchUlid'],
            batchStatus: $data['batchStatus'] === null ? null : ImportBatchStatus::from($data['batchStatus']),
            received: $data['received'],
            accepted: $data['accepted'],
            rejected: $data['rejected'],
            checksumMatch: $data['checksumMatch'],
        );
    }
}
