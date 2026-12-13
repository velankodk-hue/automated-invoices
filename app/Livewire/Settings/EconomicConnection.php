<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Economic\ConnectEconomicAgreement;
use App\Actions\Economic\DisconnectEconomicAgreement;
use App\Actions\Economic\TestEconomicConnection;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Exceptions\AgreementSwitchNeedsConfirmation;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Settings → e-conomic connection: the one company connection every user and job shares.
 * The grant token is write-only: it is cleared from the component as soon as it has been
 * submitted and is never rendered back. Connecting, replacing and disconnecting need a
 * recent password confirmation.
 */
final class EconomicConnection extends Component
{
    use ConfirmsPassword;
    use DispatchesToasts;

    /** Where a token waiting for the switch confirmation is kept (encrypted, server-side). */
    public const string PENDING_TOKEN_KEY = 'economic.pending_grant_token';

    /** How long a pending switch can wait for the typed agreement number. */
    public const int PENDING_TOKEN_SECONDS = 600;

    public bool $showConnect = false;

    public bool $confirmDisconnect = false;

    public string $grantToken = '';

    /**
     * The agreement a replacement token opens when it differs from the stored one.
     *
     * @var array{number: int, name: string}|null
     */
    #[Locked]
    public ?array $pendingSwitch = null;

    public string $confirmAgreementNumber = '';

    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);

        // A switch abandoned by leaving the page must not leave its token in the session.
        session()->forget(self::PENDING_TOKEN_KEY);
    }

    public function openConnect(): void
    {
        $this->authorize(Permission::SettingsManage->value);

        if (! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        $this->resetErrorBag();
        $this->forgetPendingSwitch();
        $this->grantToken = '';
        $this->showConnect = true;
    }

    public function closeConnect(): void
    {
        $this->forgetPendingSwitch();
        $this->grantToken = '';
        $this->showConnect = false;
    }

    /**
     * The modal closed by Esc or the scrim: drop any pending switch with it.
     */
    public function updatedShowConnect(bool $open): void
    {
        if (! $open) {
            $this->closeConnect();
        }
    }

    public function connect(ConnectEconomicAgreement $connectEconomicAgreement): void
    {
        $this->resetErrorBag();
        $this->authorize(Permission::SettingsManage->value);
        $this->ensurePasswordConfirmed();

        $token = $this->grantToken;
        $this->grantToken = '';

        try {
            $agreement = $connectEconomicAgreement->handle($this->actor(), $token);
        } catch (AgreementSwitchNeedsConfirmation $switch) {
            session()->put(self::PENDING_TOKEN_KEY, [
                'token' => Crypt::encryptString($token),
                'expires_at' => now()->addSeconds(self::PENDING_TOKEN_SECONDS)->getTimestamp(),
            ]);
            $this->pendingSwitch = ['number' => $switch->newAgreementNumber, 'name' => $switch->newCompanyName];
            $this->confirmAgreementNumber = '';

            return;
        }

        $this->connected($agreement);
    }

    public function confirmSwitch(ConnectEconomicAgreement $connectEconomicAgreement): void
    {
        $this->resetErrorBag();
        $this->authorize(Permission::SettingsManage->value);
        $this->ensurePasswordConfirmed();

        $token = $this->pendingToken();

        if ($this->pendingSwitch === null || $token === null) {
            $this->forgetPendingSwitch();

            throw ValidationException::withMessages(['grantToken' => __('The switch took too long. Paste the grant token again.')]);
        }

        $typed = trim($this->confirmAgreementNumber);

        if ($typed !== (string) $this->pendingSwitch['number']) {
            throw ValidationException::withMessages(['confirmAgreementNumber' => __('Type :number to confirm the switch.', ['number' => $this->pendingSwitch['number']])]);
        }

        try {
            $agreement = $connectEconomicAgreement->handle($this->actor(), $token, (int) $typed);
        } catch (AgreementSwitchNeedsConfirmation) {
            // The token now opens yet another agreement than the one the user confirmed.
            $this->forgetPendingSwitch();

            throw ValidationException::withMessages(['grantToken' => __('The token now opens a different agreement. Paste the grant token again.')]);
        } catch (ValidationException $exception) {
            $this->forgetPendingSwitch();

            throw $exception;
        }

        $this->connected($agreement);
    }

    public function testConnection(TestEconomicConnection $testEconomicConnection): void
    {
        $this->authorize(Permission::SettingsManage->value);

        try {
            $remote = $testEconomicConnection->handle($this->actor());
            $this->toast(__('Connection works: :name (agreement :number).', ['name' => $remote->companyName, 'number' => $remote->agreementNumber]));
        } catch (EconomicException $exception) {
            $this->toast(__('Connection failed: :reason', ['reason' => $exception->getMessage()]), Tone::Danger);
        }

        unset($this->agreement);
    }

    public function askDisconnect(): void
    {
        $this->authorize(Permission::SettingsManage->value);

        if (! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        $this->confirmDisconnect = true;
    }

    public function disconnect(DisconnectEconomicAgreement $disconnectEconomicAgreement): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->ensurePasswordConfirmed();
        $this->confirmDisconnect = false;

        $disconnectEconomicAgreement->handle($this->actor());

        unset($this->agreement);
        $this->toast(__('e-conomic has been disconnected.'));
    }

    #[Computed]
    public function agreement(): ?EconomicAgreement
    {
        return EconomicAgreement::current();
    }

    public function render(): View
    {
        $fallback = config('economic.agreement_grant_token');

        return view('livewire.settings.economic-connection', [
            // Local only: without a stored agreement the client uses the .env grant token.
            'usesEnvFallback' => ! $this->agreement() instanceof EconomicAgreement && ! app()->isProduction() && is_string($fallback) && $fallback !== '',
        ]);
    }

    /**
     * @return list<string>
     */
    protected function passwordProtectedMethods(): array
    {
        return ['openConnect', 'askDisconnect'];
    }

    private function connected(EconomicAgreement $agreement): void
    {
        $this->forgetPendingSwitch();
        $this->showConnect = false;
        unset($this->agreement);
        $this->toast(__('Connected to :name (agreement :number).', ['name' => $agreement->name, 'number' => $agreement->agreement_number]));
    }

    private function pendingToken(): ?string
    {
        $pending = session()->get(self::PENDING_TOKEN_KEY);

        if (! is_array($pending) || ! is_string($pending['token'] ?? null) || ! is_int($pending['expires_at'] ?? null)) {
            return null;
        }

        if ($pending['expires_at'] < now()->getTimestamp()) {
            session()->forget(self::PENDING_TOKEN_KEY);

            return null;
        }

        try {
            return Crypt::decryptString($pending['token']);
        } catch (DecryptException) {
            return null;
        }
    }

    private function forgetPendingSwitch(): void
    {
        session()->forget(self::PENDING_TOKEN_KEY);
        $this->pendingSwitch = null;
        $this->confirmAgreementNumber = '';
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
