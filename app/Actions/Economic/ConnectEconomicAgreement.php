<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\AgreementStatus;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Events\EconomicConnectionChanged;
use App\Exceptions\AgreementSwitchNeedsConfirmation;
use App\Jobs\RefreshAgreementCurrenciesJob;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Services\Economic\Data\AgreementData;
use App\Services\Economic\EconomicClient;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Exceptions\ProductionAgreementGuardException;
use App\Services\Economic\Resources\SelfApi;
use App\Services\Economic\Support\CredentialsResolver;
use App\Services\Economic\Support\EconomicCredentials;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Connect e-conomic, or replace the grant token. The token is tried with GET /self first
 * and only stored (encrypted) when e-conomic accepts it. The connection is shared by every
 * user and job, so moving it to a different agreement needs that agreement's number typed.
 */
final readonly class ConnectEconomicAgreement
{
    public function __construct(
        private EconomicClient $client,
        private CredentialsResolver $resolver,
        private EconomicReferenceData $referenceData,
    ) {}

    /**
     * @param  int|null  $confirmedAgreementNumber  typed by the user to confirm a switch to another agreement
     *
     * @throws AuthorizationException
     * @throws ValidationException under "grantToken"
     * @throws AgreementSwitchNeedsConfirmation when the token opens another agreement and the switch is not confirmed
     */
    public function handle(User $actor, #[SensitiveParameter] string $grantToken, ?int $confirmedAgreementNumber = null): EconomicAgreement
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $grantToken = trim($grantToken);
        Validator::make(['grantToken' => $grantToken], [
            'grantToken' => ['required', 'string', 'max:255', 'regex:/^\S+$/'],
        ])->validate();

        $remote = $this->verify($this->resolver->forGrantToken($grantToken));
        $existing = EconomicAgreement::current();

        // Invoices and customer links hold numbers that only mean something in the old agreement.
        if ($existing instanceof EconomicAgreement
            && $existing->agreement_number !== $remote->agreementNumber
            && ($existing->invoices()->exists() || $existing->customerMappings()->exists())) {
            throw ValidationException::withMessages(['grantToken' => __('This token opens agreement :new, but invoices or client links already belong to agreement :old. Use a token for agreement :old.', [
                'new' => $remote->agreementNumber,
                'old' => $existing->agreement_number,
            ])]);
        }

        if ($existing instanceof EconomicAgreement
            && $existing->agreement_number !== $remote->agreementNumber
            && $confirmedAgreementNumber !== $remote->agreementNumber) {
            throw new AgreementSwitchNeedsConfirmation($remote->agreementNumber, $remote->companyName, $existing->agreement_number);
        }

        $event = $existing?->grant_token === null ? AuditEvent::EconomicConnected : AuditEvent::EconomicTokenReplaced;
        $previousNumber = $existing?->agreement_number;

        // Lists cached for the old agreement must not show up for the new one.
        $this->referenceData->refresh();

        $agreement = $existing ?? new EconomicAgreement;
        $agreement->fill([
            'name' => $remote->companyName,
            'agreement_number' => $remote->agreementNumber,
            'grant_token' => $grantToken,
            'granted_by_name' => $remote->userName,
            'granted_by_email' => $remote->userEmail,
            'status' => AgreementStatus::Connected,
            'verified_at' => now(),
            'last_error' => null,
            // Another agreement has its own currencies: fetched again right after this.
            ...($previousNumber !== null && $previousNumber !== $remote->agreementNumber ? ['currencies' => null, 'currencies_refreshed_at' => null] : []),
        ])->save();

        Audit::record($event, $agreement, array_filter([
            'agreement_number' => $remote->agreementNumber,
            'name' => $remote->companyName,
            'previous_agreement_number' => $previousNumber !== $remote->agreementNumber ? $previousNumber : null,
        ], static fn (mixed $value): bool => $value !== null), $actor, withCorrelationId: true);

        // Queued: a failed currency call must not undo the connection. Until it runs the
        // currency rule doesn't block (the list is unknown).
        RefreshAgreementCurrenciesJob::dispatch()->afterCommit();
        EconomicConnectionChanged::dispatch($event->value);

        return $agreement;
    }

    private function verify(EconomicCredentials $credentials): AgreementData
    {
        try {
            return new SelfApi($this->client->withCredentials($credentials))->get();
        } catch (EconomicAuthenticationException) {
            throw ValidationException::withMessages(['grantToken' => __('e-conomic rejected this grant token. Check that it belongs to this app and has not been revoked.')]);
        } catch (ProductionAgreementGuardException $exception) {
            throw ValidationException::withMessages(['grantToken' => $exception->getMessage()]);
        } catch (EconomicException $exception) {
            throw ValidationException::withMessages(['grantToken' => __('e-conomic could not check the token: :reason', ['reason' => $exception->getMessage()])]);
        }
    }
}
