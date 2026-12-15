<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Enums\TripScope;
use App\Models\BillableItem;

/**
 * Rule 9: the product (1008 or 1002) can't be chosen. One blocker per real address without a
 * country, so each one can be fixed; one without a field when the hire has no real address.
 */
final class TripScopeUnresolved implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::TripScopeUnresolved;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return $item->trip_scope === TripScope::Unresolved;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        $violations = [];

        foreach ($item->locations->sortBy('sequence') as $location) {
            if ($location->is_placeholder || $location->country_code !== null) {
                continue;
            }

            $violations[] = new BlockerViolation(
                $this->type(),
                'locations.'.$location->sequence.'.address',
                'No country found for ":address".',
                ['address' => $location->address],
                ['location_id' => $location->id, 'address_hash' => $location->address_hash],
            );
        }

        return $violations !== [] ? $violations : [new BlockerViolation($this->type(), null, 'No address names a place and the city gives no country.')];
    }
}
