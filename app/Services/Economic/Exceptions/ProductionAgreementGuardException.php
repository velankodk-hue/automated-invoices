<?php

declare(strict_types=1);

namespace App\Services\Economic\Exceptions;

/**
 * Outside production the client refuses to talk to an agreement listed in
 * ECONOMIC_PRODUCTION_AGREEMENTS, so development can never touch the real books.
 */
final class ProductionAgreementGuardException extends EconomicException
{
    public static function for(int $agreementNumber, string $environment): self
    {
        return new self(sprintf(
            'Refusing to call e-conomic: agreement %d is a production agreement (ECONOMIC_PRODUCTION_AGREEMENTS) and this is the "%s" environment. Use the test company.',
            $agreementNumber,
            $environment,
        ));
    }
}
