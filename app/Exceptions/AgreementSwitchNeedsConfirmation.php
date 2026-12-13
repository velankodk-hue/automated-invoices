<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The new grant token opens a different e-conomic agreement than the stored one. Switching
 * moves every user and job to another company, so the new agreement number must be typed.
 */
final class AgreementSwitchNeedsConfirmation extends RuntimeException
{
    public function __construct(
        public readonly int $newAgreementNumber,
        public readonly string $newCompanyName,
        public readonly int $currentAgreementNumber,
    ) {
        parent::__construct(sprintf('The token opens agreement %d instead of %d; confirm the switch by typing %d.', $newAgreementNumber, $currentAgreementNumber, $newAgreementNumber));
    }
}
