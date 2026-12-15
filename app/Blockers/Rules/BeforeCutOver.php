<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Ingestion\CanonicalValidator;
use App\Models\BillableItem;

/**
 * Rule 3: the pickup date, in the display time zone as at ingest, is before the source's
 * cut-over (the date was moved later after the hire arrived). Ingest filters such hires out.
 */
final class BeforeCutOver implements BlockerRule
{
    public function type(): BlockerType
    {
        return BlockerType::BeforeCutOver;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return $context->source($item)->cut_over_date !== null;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        $cutOver = $context->source($item)->cut_over_date?->toDateString();
        $serviceDate = CanonicalValidator::serviceDate($item->service_started_at);

        if ($cutOver === null || $serviceDate >= $cutOver) {
            return [];
        }

        return [new BlockerViolation($this->type(), 'item.service_started_at', 'The pickup date :date is before the cut-over date :cut_over.', ['date' => $serviceDate, 'cut_over' => $cutOver])];
    }
}
