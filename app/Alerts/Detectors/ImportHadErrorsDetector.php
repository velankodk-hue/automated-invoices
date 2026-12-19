<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Enums\ImportBatchStatus;
use App\Models\ImportBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A run of the last 7 days that finished with data errors or a checksum that didn't match
 * (decisions log, phase 5). Reported once; older runs drop out silently.
 */
final class ImportHadErrorsDetector implements AlertDetector
{
    public const int DAYS = 7;

    public function condition(): AlertCondition
    {
        return AlertCondition::ImportHadErrors;
    }

    public function detect(): array
    {
        return array_values(ImportBatch::query()
            ->with('source:id,name')
            ->where('is_dry_run', false)
            ->where('finished_at', '>=', CarbonImmutable::now()->subDays(self::DAYS))
            ->where(static fn (Builder $query) => $query
                ->where('status', ImportBatchStatus::CompletedWithErrors)
                ->orWhere('checksum_match', false))
            ->orderBy('id')
            ->get()
            ->map(static fn (ImportBatch $batch): AlertSubject => new AlertSubject('batch:'.$batch->id, [
                'source' => $batch->source->name,
                'batch' => $batch->ulid,
                'received' => $batch->received_count,
                'rejected' => $batch->rejected_count,
                'checksum_mismatch' => $batch->checksum_match === false ? 1 : 0,
            ]))
            ->all());
    }
}
