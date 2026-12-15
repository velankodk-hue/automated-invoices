<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;

/** Rule 5: CDS sent no price, or zero. */
final class AmountInvalid implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::AmountInvalid;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return true;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        if ($item->amount_minor !== null && $item->amount_minor > 0) {
            return [];
        }

        return [new BlockerViolation($this->type(), 'pricing.full_revenue_inc_tax', $item->amount_minor === null
            ? 'The source sent no amount. Correct it in the source or exclude the hire.'
            : 'The amount is zero. Correct it in the source or exclude the hire.')];
    }
}
