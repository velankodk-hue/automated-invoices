<?php

declare(strict_types=1);

namespace App\Blockers\Contracts;

use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;

/**
 * One computed blocker rule. Rules are pure: they read only the item and the context, which
 * was loaded once for the whole batch, and never query or call e-conomic.
 */
interface BlockerRule
{
    public function type(): BlockerType;

    /** A cheap guard, e.g. the merchant rule only for clients that may pay by link. */
    public function appliesTo(BillableItem $item, EvaluationContext $context): bool;

    /**
     * @return list<BlockerViolation> empty when the rule passes
     */
    public function evaluate(BillableItem $item, EvaluationContext $context): array;
}
