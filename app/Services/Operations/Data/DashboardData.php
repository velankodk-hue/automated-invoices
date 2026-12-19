<?php

declare(strict_types=1);

namespace App\Services\Operations\Data;

use Carbon\CarbonImmutable;

/**
 * Everything the dashboard shows that is the same for every reader, cached briefly together.
 * "Your blockers" is filtered per reader from blockerCounts.
 *
 * @phpstan-import-type CountsArray from DashboardCounts
 * @phpstan-import-type SourceArray from SourceImportStatus
 *
 * @phpstan-type DashboardArray array{counts: CountsArray, sources: list<SourceArray>, blockerCounts: array<string, int>, missedRunAlertHours: int, loadedAt: string}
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

    /**
     * For the cache, which stores no objects (cache.serializable_classes).
     *
     * @return DashboardArray
     */
    public function toArray(): array
    {
        return [
            'counts' => $this->counts->toArray(),
            'sources' => array_map(static fn (SourceImportStatus $source): array => $source->toArray(), $this->sources),
            'blockerCounts' => $this->blockerCounts,
            'missedRunAlertHours' => $this->missedRunAlertHours,
            'loadedAt' => $this->loadedAt->format(DATE_RFC3339_EXTENDED),
        ];
    }

    /**
     * @param  DashboardArray  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            counts: DashboardCounts::fromArray($data['counts']),
            sources: array_map(SourceImportStatus::fromArray(...), $data['sources']),
            blockerCounts: $data['blockerCounts'],
            missedRunAlertHours: $data['missedRunAlertHours'],
            loadedAt: CarbonImmutable::parse($data['loadedAt']),
        );
    }
}
