<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateSecuritySettings;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use App\Settings\SecuritySettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Users & roles → Security. Saving needs a recent password confirmation.
 */
final class Security extends Component
{
    use ConfirmsPassword;
    use DispatchesToasts;

    public bool $requireTwoFactorForAdmins = true;

    /** A string, so clearing the number field is a validation error rather than a type error. */
    public string $twoFactorGraceDays = '7';

    public function mount(SecuritySettings $settings): void
    {
        $this->authorize('manageSecuritySettings');
        $this->requireTwoFactorForAdmins = $settings->require_two_factor_for_admins;
        $this->twoFactorGraceDays = (string) $settings->two_factor_grace_days;
    }

    public function save(UpdateSecuritySettings $updateSecuritySettings): void
    {
        $this->resetErrorBag();
        $this->authorize('manageSecuritySettings');

        $this->validate([
            'twoFactorGraceDays' => ['required', 'integer', 'min:0', 'max:'.UpdateSecuritySettings::MAX_GRACE_DAYS],
        ]);

        if (! $this->confirmPasswordThen(__FUNCTION__)) {
            return;
        }

        $updateSecuritySettings->handle($this->user(), $this->requireTwoFactorForAdmins, (int) $this->twoFactorGraceDays);

        $this->toast(__('Security settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.settings.security', ['maxGraceDays' => UpdateSecuritySettings::MAX_GRACE_DAYS]);
    }

    /**
     * @return list<string>
     */
    protected function passwordProtectedMethods(): array
    {
        return ['save'];
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
