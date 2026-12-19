<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

/**
 * The dashboard's tile counts (LoadDashboard).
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
}
