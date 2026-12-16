<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Services\Customers\Data\CustomerCandidate;

/**
 * Rule 7: the client has no active link to a customer on the current agreement. The lookup's
 * candidates, stored on the client, go in the context for the Link modal.
 */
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

        $candidates = array_map(static fn (CustomerCandidate $candidate): array => $candidate->toArray(), $item->sourceClient->candidates());

        return [new BlockerViolation($this->type(), 'client.code', 'Client :code (:name) is not linked to an e-conomic customer.', [
            'code' => $item->sourceClient->external_code,
            'name' => $item->sourceClient->name,
        ], $candidates === [] ? [] : ['candidates' => $candidates])];
    }
}
