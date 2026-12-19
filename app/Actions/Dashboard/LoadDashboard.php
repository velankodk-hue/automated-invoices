<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Enums\ItemStatus;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\ItemBlocker;
use App\Models\Source;
use App\Services\Operations\Data\DashboardCounts;
use App\Services\Operations\Data\DashboardData;
use App\Services\Operations\Data\SourceImportStatus;
use App\Settings\InvoicingSettings;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The dashboard's counts, imports and blocker counts: a few grouped queries on our own
 * database, cached for dashboard_cache_seconds. Never calls e-conomic.
 */
final readonly class LoadDashboard
{
    public const string CACHE_KEY = 'dashboard:data';

    public function __construct(private InvoicingSettings $settings) {}

    public function handle(): DashboardData
    {
        // Cached as an array: the cache stores no objects (cache.serializable_classes).
        return DashboardData::fromArray(Cache::remember(self::CACHE_KEY, (int) config('operations.dashboard_cache_seconds'), fn (): array => new DashboardData(
            counts: $this->counts(),
            sources: $this->sources(),
            blockerCounts: $this->blockerCounts(),
            missedRunAlertHours: $this->settings->missed_run_alert_hours,
            loadedAt: CarbonImmutable::now(),
        )->toArray()));
    }

    private function counts(): DashboardCounts
    {
        $items = BillableItem::query()->toBase()
            ->selectRaw('SUM(status = ?) AS blocked', [ItemStatus::Blocked->value])
            ->selectRaw('SUM(status = ?) AS queued', [ItemStatus::Queued->value])
            ->selectRaw('SUM(status = ?) AS creating', [ItemStatus::CreatingDraft->value])
            ->selectRaw('SUM(status = ?) AS failed', [ItemStatus::Failed->value])
            ->selectRaw('SUM(changed_after_draft_at IS NOT NULL) AS changed')
            ->first();

        // "Today" is the Copenhagen day, as the invoice date is.
        $zone = Format::displayTimezone();
        $dayStart = CarbonImmutable::now($zone)->startOfDay()->utc();

        $invoices = Invoice::query()->toBase()
            ->selectRaw('SUM(draft_created_at >= ? AND draft_created_at < ?) AS today', [$dayStart, $dayStart->addDay()])
            ->selectRaw('SUM(total_mismatch_at IS NOT NULL) AS mismatch')
            ->selectRaw('SUM(vat_unexpected_at IS NOT NULL) AS vat')
            ->first();

        return new DashboardCounts(
            blocked: (int) ($items->blocked ?? 0),
            queued: (int) ($items->queued ?? 0),
            creatingDraft: (int) ($items->creating ?? 0),
            draftsCreatedToday: (int) ($invoices->today ?? 0),
            failed: (int) ($items->failed ?? 0),
            changedAfterDraft: (int) ($items->changed ?? 0),
            totalMismatch: (int) ($invoices->mismatch ?? 0),
            unexpectedVat: (int) ($invoices->vat ?? 0),
        );
    }

    /**
     * @return list<SourceImportStatus>
     */
    private function sources(): array
    {
        $sources = Source::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'last_import_at']);
        $overdueBefore = CarbonImmutable::now()->subHours($this->settings->missed_run_alert_hours);
        $interval = (int) config('operations.expected_run_interval_hours');

        // The latest finished, real batch per source, in one query.
        $batches = ImportBatch::query()
            ->whereIn('id', ImportBatch::query()
                ->selectRaw('MAX(id)')
                ->whereIn('source_id', $sources->modelKeys())
                ->whereNotNull('finished_at')
                ->where('is_dry_run', false)
                ->groupBy('source_id'))
            ->get()
            ->keyBy('source_id');

        return array_values($sources->map(static function (Source $source) use ($batches, $overdueBefore, $interval): SourceImportStatus {
            $batch = $batches->get($source->id);
            $last = $source->last_import_at;

            return new SourceImportStatus(
                name: $source->name,
                lastImportAt: $last,
                nextExpectedAt: $last?->addHours($interval),
                overdue: $last !== null && $last->lessThan($overdueBefore),
                batchUlid: $batch?->ulid,
                batchStatus: $batch?->status,
                received: $batch?->received_count,
                accepted: $batch?->accepted_count,
                rejected: $batch?->rejected_count,
                checksumMatch: $batch?->checksum_match,
            );
        })->all());
    }

    /**
     * @return array<string, int>
     */
    private function blockerCounts(): array
    {
        return ItemBlocker::query()->toBase()
            ->whereNull('resolved_at')
            ->selectRaw('type, COUNT(DISTINCT billable_item_id) AS hires')
            ->groupBy('type')
            ->pluck('hires', 'type')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }
}
