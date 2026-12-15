<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;

/** Rule 1: no draft can be created without a connected e-conomic agreement. */
final class EconomicConnectionFailed implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::EconomicConnectionFailed;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return true;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        if ($context->agreement?->isConnected() === true) {
            return [];
        }

        return [new BlockerViolation($this->type(), null, $context->agreement instanceof EconomicAgreement
            ? 'The e-conomic connection is not working. Reconnect it in Settings.'
            : 'e-conomic is not connected. Connect it in Settings.')];
    }
}
