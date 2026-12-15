<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;

/** Rule 4: the status in the source is no longer importable (the list was narrowed). */
final class StatusNotImportable implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::StatusNotImportable;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return true;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        $importable = $context->source($item)->importable_statuses;

        if (in_array($item->status_in_source, $importable, true)) {
            return [];
        }

        return [new BlockerViolation($this->type(), 'item.status_in_source', 'The status ":status" is not importable (importable: :importable).', ['status' => $item->status_in_source, 'importable' => implode(', ', $importable)])];
    }
}
