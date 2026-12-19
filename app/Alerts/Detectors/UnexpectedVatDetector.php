<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Models\Invoice;

/**
 * e-conomic added VAT to a draft; the app never decides VAT (decisions log, phase 8), so the draft is kept and flagged.
 */
final class UnexpectedVatDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::UnexpectedVat;
    }

    public function detect(): array
    {
        return array_values(Invoice::query()
            ->whereNotNull('vat_unexpected_at')
            ->orderBy('id')
            ->get(['id', 'reference'])
            ->map(static fn (Invoice $invoice): AlertSubject => new AlertSubject('invoice:'.$invoice->id, ['ref' => $invoice->reference]))
            ->all());
    }
}
