<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use Illuminate\Support\Facades\Log;

/**
 * Rule 6: the hire's currency isn't enabled on the agreement. Reads the stored list
 * (economic_agreements.currencies), never an expiring cache; before the first refresh the list
 * is unknown and the rule doesn't block, so a cold start doesn't block every hire.
 */
final class CurrencyNotEnabled implements BlockerRule
{
    private bool $warned = false;

    public function type(): BlockerType
    {
        return BlockerType::CurrencyNotEnabled;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return $context->agreement instanceof EconomicAgreement;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        $currencies = $context->agreement?->currencies;

        if ($currencies === null) {
            if (! $this->warned) {
                $this->warned = true;
                Log::warning('The agreement\'s currencies were never refreshed; the currency rule passes until they are.');
            }

            return [];
        }

        if (in_array($item->currency, $currencies, true)) {
            return [];
        }

        return [new BlockerViolation($this->type(), 'pricing.currency', 'The currency :currency is not enabled in e-conomic.', ['currency' => $item->currency])];
    }
}
