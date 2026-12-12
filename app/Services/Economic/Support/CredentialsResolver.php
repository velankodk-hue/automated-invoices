<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use App\Models\EconomicAgreement;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use SensitiveParameter;

/**
 * Where the tokens come from: the stored agreement (Settings → e-conomic connection), or,
 * outside production and only while no agreement was ever stored, ECONOMIC_AGREEMENT_GRANT_TOKEN.
 */
final class CredentialsResolver
{
    /**
     * Credentials for normal calls: the agreement must be connected.
     *
     * @throws EconomicNotConnectedException
     */
    public function resolve(): EconomicCredentials
    {
        $agreement = EconomicAgreement::current();

        if ($agreement instanceof EconomicAgreement) {
            if (! $agreement->isConnected()) {
                throw new EconomicNotConnectedException(__('e-conomic is not connected. Connect it in Settings → e-conomic connection.'));
            }

            return $this->forStoredAgreement($agreement);
        }

        $fallback = config('economic.agreement_grant_token');

        if (! app()->isProduction() && is_string($fallback) && $fallback !== '') {
            return $this->forGrantToken($fallback);
        }

        throw new EconomicNotConnectedException(__('e-conomic is not connected. Connect it in Settings → e-conomic connection.'));
    }

    /**
     * The stored token whatever the status, so "Test connection" can re-check an invalid one.
     *
     * @throws EconomicNotConnectedException when the token was cleared (disconnected)
     */
    public function forStoredAgreement(EconomicAgreement $agreement): EconomicCredentials
    {
        if ($agreement->grant_token === null || $agreement->grant_token === '') {
            throw new EconomicNotConnectedException(__('e-conomic is not connected. Connect it in Settings → e-conomic connection.'));
        }

        return new EconomicCredentials($this->appSecretToken(), $agreement->grant_token, $agreement->agreement_number);
    }

    /**
     * A grant token that is not stored yet (the Connect flow tests it first).
     */
    public function forGrantToken(#[SensitiveParameter] string $grantToken): EconomicCredentials
    {
        return new EconomicCredentials($this->appSecretToken(), $grantToken);
    }

    /**
     * What cached data belongs to: the stored agreement's number, else the env fallback's
     * fingerprint, else null (nothing can be cached). Works while disconnected or invalid.
     */
    public function scope(): ?string
    {
        $agreement = EconomicAgreement::current();

        if ($agreement instanceof EconomicAgreement) {
            return (string) $agreement->agreement_number;
        }

        try {
            return $this->resolve()->fingerprint();
        } catch (EconomicNotConnectedException) {
            return null;
        }
    }

    /**
     * Whether calls can be made at all, without calling e-conomic.
     */
    public function isConfigured(): bool
    {
        try {
            $this->resolve();

            return true;
        } catch (EconomicNotConnectedException) {
            return false;
        }
    }

    private function appSecretToken(): string
    {
        $token = config('economic.app_secret_token');

        if (! is_string($token) || $token === '') {
            throw new EconomicNotConnectedException(__('ECONOMIC_APP_SECRET_TOKEN is not set.'));
        }

        return $token;
    }
}
