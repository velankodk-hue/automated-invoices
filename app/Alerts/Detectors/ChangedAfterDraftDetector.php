<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Models\BillableItem;

/**
 * The source changed a hire after its draft was created. Resolved by "Update draft in
 * e-conomic", "Mark reviewed" or a revert in the source (all clear the flag).
 */
final class ChangedAfterDraftDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::ChangedAfterDraft;
    }

    public function detect(): array
    {
        return array_values(BillableItem::query()
            ->whereNotNull('changed_after_draft_at')
            ->orderBy('id')
            ->get(['id', 'external_ref'])
            ->map(static fn (BillableItem $item): AlertSubject => new AlertSubject('item:'.$item->id, ['ref' => $item->external_ref]))
            ->all());
    }
}
