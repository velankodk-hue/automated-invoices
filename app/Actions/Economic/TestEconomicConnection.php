<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\AgreementStatus;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Events\EconomicConnectionChanged;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Services\Economic\Data\AgreementData;
use App\Services\Economic\EconomicClient;
use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use App\Services\Economic\Resources\SelfApi;
use App\Services\Economic\Support\CredentialsResolver;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * "Test connection": GET /self with the stored token (or the local fallback). Updates the
 * agreement's status: a rejected token makes it invalid, success makes it connected again.
 */
final readonly class TestEconomicConnection
{
    public function __construct(
        private EconomicClient $client,
        private CredentialsResolver $resolver,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws EconomicException when the test fails (the agreement row is updated first)
     */
    public function handle(User $actor): AgreementData
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $agreement = EconomicAgreement::current();

        try {
            $credentials = $agreement instanceof EconomicAgreement
                ? $this->resolver->forStoredAgreement($agreement)
                : $this->resolver->resolve();

            $remote = new SelfApi($this->client->withCredentials($credentials))->get();

            if ($agreement instanceof EconomicAgreement && $remote->agreementNumber !== $agreement->agreement_number) {
                throw new EconomicAuthenticationException(__('The token now opens agreement :new instead of :old.', [
                    'new' => $remote->agreementNumber,
                    'old' => $agreement->agreement_number,
                ]));
            }
        } catch (EconomicException $exception) {
            $this->recordFailure($actor, $agreement, $exception);

            throw $exception;
        }

        $wasConnected = $agreement?->status === AgreementStatus::Connected;

        $agreement?->update([
            'name' => $remote->companyName,
            'granted_by_name' => $remote->userName,
            'granted_by_email' => $remote->userEmail,
            'status' => AgreementStatus::Connected,
            'verified_at' => now(),
            'last_error' => null,
        ]);

        Audit::record(AuditEvent::EconomicConnectionTested, $agreement, ['result' => 'ok', 'agreement_number' => $remote->agreementNumber], $actor, withCorrelationId: true);

        // Only a change of status can change what blocks; a routine OK test re-checks nothing.
        if ($agreement instanceof EconomicAgreement && ! $wasConnected) {
            EconomicConnectionChanged::dispatch('tested');
        }

        return $remote;
    }

    private function recordFailure(User $actor, ?EconomicAgreement $agreement, EconomicException $exception): void
    {
        if ($agreement instanceof EconomicAgreement && ! $exception instanceof EconomicNotConnectedException) {
            $wasConnected = $agreement->status === AgreementStatus::Connected;

            // Only a rejected token says the connection is broken; an outage says nothing about it.
            $agreement->update(array_filter([
                'status' => $exception instanceof EconomicAuthenticationException ? AgreementStatus::Invalid : null,
                'last_error' => $exception->getMessage(),
            ], static fn (mixed $value): bool => $value !== null));

            if ($wasConnected && $exception instanceof EconomicAuthenticationException) {
                EconomicConnectionChanged::dispatch('invalid');
            }
        }

        Audit::record(AuditEvent::EconomicConnectionTested, $agreement, ['result' => 'failed', 'error' => class_basename($exception)], $actor, withCorrelationId: true);
    }
}
