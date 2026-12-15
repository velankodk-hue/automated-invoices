<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\MerchantChargeDecision;

/** Rule 10: for a client that may pay by link, staff answer whether this hire is paid by link. */
final class MerchantChargeUnanswered implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::MerchantChargeUnanswered;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return $item->sourceClient->may_pay_by_link;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        if ($context->decision($item) instanceof MerchantChargeDecision) {
            return [];
        }

        return [new BlockerViolation($this->type(), 'pricing.merchant_charge', 'Is this hire paid by payment link? Answer Yes or No.')];
    }
}
