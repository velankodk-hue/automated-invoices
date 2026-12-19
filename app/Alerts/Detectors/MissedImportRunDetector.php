<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Models\Source;
use App\Settings\InvoicingSettings;
use Carbon\CarbonImmutable;

/**
 * An active source with no finished run for missed_run_alert_hours. Every run leaves a trace,
 * an empty one too (decisions log, phase 5), so last_import_at is enough. A source that never
 * imported isn't reported: its scheduled task hasn't started yet.
 */
final readonly class MissedImportRunDetector implements AlertDetector
{
    public function __construct(private InvoicingSettings $settings) {}

    public function condition(): AlertCondition
    {
        return AlertCondition::MissedImportRun;
    }

    public function detect(): array
    {
        $hours = $this->settings->missed_run_alert_hours;

        return array_values(Source::query()
            ->where('is_active', true)
            ->whereNotNull('last_import_at')
            ->where('last_import_at', '<', CarbonImmutable::now()->subHours($hours))
            ->orderBy('id')
            ->get(['id', 'name', 'last_import_at'])
            ->map(static fn (Source $source): AlertSubject => new AlertSubject('source:'.$source->id, [
                'source' => $source->name,
                'hours' => $hours,
                'last_import_at' => $source->last_import_at?->toIso8601String(),
            ]))
            ->all());
    }
}
