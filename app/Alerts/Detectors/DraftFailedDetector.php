<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Enums\ItemStatus;
use App\Models\BillableItem;

/**
 * A hire whose draft job used up its tries (status failed). Resolved when the hire leaves
 * failed (Retry, a fix, Exclude).
 */
final class DraftFailedDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::DraftFailed;
    }

    public function detect(): array
    {
        return array_values(BillableItem::query()
            ->where('status', ItemStatus::Failed)
            ->orderBy('id')
            ->get(['id', 'external_ref'])
            ->map(static fn (BillableItem $item): AlertSubject => new AlertSubject('item:'.$item->id, ['ref' => $item->external_ref]))
            ->all());
    }
}
