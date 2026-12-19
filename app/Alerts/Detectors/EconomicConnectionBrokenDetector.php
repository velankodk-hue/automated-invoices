<?php

declare(strict_types=1);

namespace App\Alerts\Detectors;

use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AgreementStatus;
use App\Enums\AlertCondition;
use App\Models\EconomicAgreement;

/**
 * The current agreement is invalid (e-conomic refused its token) or revoked (disconnected).
 * The state is what the last call or connection test left; this never calls e-conomic.
 */
final class EconomicConnectionBrokenDetector implements AlertDetector
{
    public function condition(): AlertCondition
    {
        return AlertCondition::EconomicConnectionBroken;
    }

    public function detect(): array
    {
        $agreement = EconomicAgreement::current();

        if (! $agreement instanceof EconomicAgreement || $agreement->status === AgreementStatus::Connected) {
            return [];
        }

        return [new AlertSubject('agreement:'.$agreement->id, ['status' => $agreement->status->value])];
    }
}
