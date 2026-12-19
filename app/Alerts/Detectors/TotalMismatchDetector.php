<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Models\Invoice;

/**
 * e-conomic's net total differs from ours; the draft is kept and flagged.
 */
final class TotalMismatchDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::TotalMismatch;
    }

    public function detect(): array
    {
        return array_values(Invoice::query()
            ->whereNotNull('total_mismatch_at')
            ->orderBy('id')
            ->get(['id', 'reference'])
            ->map(static fn (Invoice $invoice): AlertSubject => new AlertSubject('invoice:'.$invoice->id, ['ref' => $invoice->reference]))
            ->all());
    }
}
