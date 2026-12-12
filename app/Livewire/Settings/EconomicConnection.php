<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Economic\ConnectEconomicAgreement;
use App\Actions\Economic\DisconnectEconomicAgreement;
use App\Actions\Economic\TestEconomicConnection;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Settings → e-conomic connection. The grant token is write-only: it is cleared from the
 * component as soon as it has been submitted and is never rendered back.
 */
final class EconomicConnection extends Component
{
    use DispatchesToasts;

    public bool $showConnect = false;

    public bool $confirmDisconnect = false;

    public string $grantToken = '';

    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);
    }

    public function openConnect(): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->resetErrorBag();
        $this->grantToken = '';
        $this->showConnect = true;
    }

    public function connect(ConnectEconomicAgreement $connectEconomicAgreement): void
    {
        $this->resetErrorBag();
        $this->authorize(Permission::SettingsManage->value);

        $token = $this->grantToken;
        $this->grantToken = '';

        $agreement = $connectEconomicAgreement->handle($this->actor(), $token);

        $this->showConnect = false;
        unset($this->agreement);
        $this->toast(__('Connected to :name (agreement :number).', ['name' => $agreement->name, 'number' => $agreement->agreement_number]));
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

    public function disconnect(DisconnectEconomicAgreement $disconnectEconomicAgreement): void
    {
        $this->authorize(Permission::SettingsManage->value);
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

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
