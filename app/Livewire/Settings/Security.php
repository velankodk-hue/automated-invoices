<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateSecuritySettings;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use App\Settings\SecuritySettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Users & roles → Security.
 */
final class Security extends Component
{
    use DispatchesToasts;

    public bool $requireTwoFactorForAdmins = true;

    public function mount(SecuritySettings $settings): void
    {
        $this->authorize('manageSecuritySettings');
        $this->requireTwoFactorForAdmins = $settings->require_two_factor_for_admins;
    }

    public function save(UpdateSecuritySettings $updateSecuritySettings): void
    {
        $this->resetErrorBag();
        $this->authorize('manageSecuritySettings');

        $updateSecuritySettings->handle($this->user(), $this->requireTwoFactorForAdmins);

        $this->toast(__('Security settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.settings.security');
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
