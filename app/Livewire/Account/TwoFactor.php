<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Actions\Account\ConfirmPassword;
use App\Actions\Account\ConfirmTwoFactor;
use App\Actions\Account\DisableTwoFactor;
use App\Actions\Account\EnableTwoFactor;
use App\Actions\Account\RegenerateRecoveryCodes;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\User;
use App\Support\TwoFactorRequirement;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Account → Two-factor: set up with an authenticator app, recovery codes, turn off.
 * Every change needs a recently confirmed password, as Fortify's own routes do.
 */
final class TwoFactor extends Component
{
    use DispatchesToasts;

    public string $confirmPassword = '';

    public string $code = '';

    /** True right after confirming or regenerating, so the codes are shown once. */
    public bool $showRecoveryCodes = false;

    public bool $confirmDisable = false;

    public function passwordConfirmed(): bool
    {
        return ConfirmPassword::isRecent(session()->driver());
    }

    public function submitPassword(ConfirmPassword $confirm): void
    {
        $this->resetErrorBag();
        try {
            $confirm->handle($this->user(), $this->confirmPassword, session()->driver());
        } finally {
            $this->reset('confirmPassword');
        }
    }

    public function enable(EnableTwoFactor $enable): void
    {
        $this->resetErrorBag();
        $this->ensurePasswordConfirmed();

        $enable->handle($this->user());
        $this->reset('code', 'showRecoveryCodes');
    }

    public function confirm(ConfirmTwoFactor $confirm): void
    {
        $this->resetErrorBag();
        $this->ensurePasswordConfirmed();

        $confirm->handle($this->user(), $this->code);

        $this->reset('code');
        $this->showRecoveryCodes = true;
        $this->toast(__('Two-factor authentication is on.'));
    }

    public function regenerate(RegenerateRecoveryCodes $regenerate): void
    {
        $this->resetErrorBag();
        $this->ensurePasswordConfirmed();

        $regenerate->handle($this->user());
        $this->showRecoveryCodes = true;
        $this->toast(__('New recovery codes created. The old ones no longer work.'));
    }

    /**
     * Also cancels a setup that was never confirmed. Admins who must keep two-factor
     * can only cancel a pending setup, not turn a confirmed one off.
     */
    public function disable(DisableTwoFactor $disable, TwoFactorRequirement $requirement): void
    {
        $this->resetErrorBag();
        $this->ensurePasswordConfirmed();
        abort_if($requirement->appliesTo($this->user()) && $this->user()->hasTwoFactorEnabled(), 403);
        $this->confirmDisable = false;

        $disable->handle($this->user());
        $this->reset('code', 'showRecoveryCodes');
        $this->toast(__('Two-factor authentication is off.'));
    }

    public function render(TwoFactorRequirement $requirement): View
    {
        $user = $this->user();

        return view('livewire.account.two-factor', [
            'user' => $user,
            'enabled' => $user->hasTwoFactorEnabled(),
            'pending' => $user->two_factor_secret !== null && ! $user->hasTwoFactorEnabled(),
            'required' => $requirement->appliesTo($user),
            'graceEndsAt' => $requirement->inGracePeriod($user) ? $requirement->graceEndsAt($user) : null,
            'recoveryCodes' => $this->showRecoveryCodes ? $user->recoveryCodes() : [],
        ]);
    }

    private function ensurePasswordConfirmed(): void
    {
        abort_unless($this->passwordConfirmed(), 423, __('Confirm your password first.'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
