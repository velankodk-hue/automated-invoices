<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;

/** Rule 8: an ad hoc hire goes to the shared ad hoc customer, so the real recipient is typed in. */
final class AdhocRecipientMissing implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::AdhocRecipientMissing;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return $item->sourceClient->is_adhoc;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        if (trim((string) $item->recipient_name) !== '') {
            return [];
        }

        return [new BlockerViolation($this->type(), 'invoice.recipient_name', 'An ad hoc hire needs the recipient\'s name.')];
    }
}
