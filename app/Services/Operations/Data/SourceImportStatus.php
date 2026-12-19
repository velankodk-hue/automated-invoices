<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

use App\Enums\ImportBatchStatus;
use Carbon\CarbonImmutable;

/**
 * One active source's last import for the dashboard: when it ran, what its last finished
 * batch brought, and whether a run is overdue (missed_run_alert_hours).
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
}
