<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use SensitiveParameter;

/**
 * The two tokens for one agreement. agreementNumber is known when they come from a stored
 * agreement and null for the local env fallback (the production guard then asks /self).
 */
final readonly class EconomicCredentials
{
    public function __construct(
        #[SensitiveParameter] public string $appSecretToken,
        #[SensitiveParameter] public string $grantToken,
        public ?int $agreementNumber = null,
    ) {}

    /**
     * Never print the tokens, e.g. in an exception trace or dump.
     *
     * @return array<string, int|string|null>
     */
    public function __debugInfo(): array
    {
        return ['agreementNumber' => $this->agreementNumber, 'fingerprint' => $this->fingerprint()];
    }

    /**
     * Identifies the grant without revealing it: cache and rate-limit keys.
     */
    public function fingerprint(): string
    {
        return substr(hash('sha256', $this->grantToken), 0, 16);
    }

    /**
     * @return list<string>
     */
    public function secrets(): array
    {
        return [$this->appSecretToken, $this->grantToken];
    }
}
