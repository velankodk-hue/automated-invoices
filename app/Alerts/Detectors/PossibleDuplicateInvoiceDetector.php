<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Enums\BlockerType;
use App\Models\ItemBlocker;

/**
 * A hire with an open possible-duplicate blocker: an invoice in e-conomic already names its
 * ref (rule 12). Resolved when the blocker closes (a later check, Exclude or an override).
 */
final class PossibleDuplicateInvoiceDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::PossibleDuplicateInvoice;
    }

    public function detect(): array
    {
        return array_values(ItemBlocker::query()
            ->with('billableItem:id,external_ref')
            ->where('type', BlockerType::PossibleDuplicateInvoice)
            ->whereNull('resolved_at')
            ->orderBy('billable_item_id')
            ->get(['id', 'billable_item_id'])
            ->unique('billable_item_id')
            ->map(static fn (ItemBlocker $blocker): AlertSubject => new AlertSubject('item:'.$blocker->billable_item_id, ['ref' => $blocker->billableItem->external_ref]))
            ->all());
    }
}
