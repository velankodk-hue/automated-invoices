<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\CustomerMapping;

/** Rule 7: the client has no active link to a customer on the current agreement. */
final class CustomerNotLinked implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::CustomerNotLinked;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return true;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        if ($context->mapping($item) instanceof CustomerMapping) {
            return [];
        }

        return [new BlockerViolation($this->type(), 'client.code', 'Client :code (:name) is not linked to an e-conomic customer.', [
            'code' => $item->sourceClient->external_code,
            'name' => $item->sourceClient->name,
        ])];
    }
}
