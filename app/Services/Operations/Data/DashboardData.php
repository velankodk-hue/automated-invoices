<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

use Carbon\CarbonImmutable;

/**
 * Everything the dashboard shows that is the same for every reader, cached briefly together.
 * "Your blockers" is filtered per reader from blockerCounts.
 */
final readonly class DashboardData
{
    /**
     * @param  list<SourceImportStatus>  $sources
     * @param  array<string, int>  $blockerCounts  hires with an open blocker, per BlockerType value
     */
    public function __construct(
        public DashboardCounts $counts,
        public array $sources,
        public array $blockerCounts,
        public int $missedRunAlertHours,
        public CarbonImmutable $loadedAt,
    ) {}
}
