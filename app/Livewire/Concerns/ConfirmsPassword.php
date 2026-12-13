<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Account\ConfirmPassword;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * Step-up confirmation for dangerous actions: the password must have been confirmed in the
 * last auth.password_timeout seconds (the same session timestamp the two-factor screen and
 * Fortify's password.confirm use). Otherwise the password modal opens and, once confirmed,
 * the action the user clicked runs.
 *
 * A component lists its protected methods in passwordProtectedMethods() and renders
 * <x-ui.password-confirmation />. Each protected method starts with
 * `if (! $this->confirmPasswordThen(__FUNCTION__)) { return; }`, or calls
 * ensurePasswordConfirmed() when the prompt was already shown by an earlier step.
 */
trait ConfirmsPassword
{
    public bool $showPasswordConfirmation = false;

    public string $confirmablePassword = '';

    /** The protected method to run after the password is confirmed. Locked: the browser can't choose it. */
    #[Locked]
    public ?string $afterPasswordConfirmed = null;

    public function passwordRecentlyConfirmed(): bool
    {
        return ConfirmPassword::isRecent(session()->driver());
    }

    public function submitPasswordConfirmation(ConfirmPassword $confirmPassword): void
    {
        $this->resetErrorBag(['confirm_password', 'current_password']);

        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        try {
            $confirmPassword->handle($user, $this->confirmablePassword, session()->driver());
        } finally {
            $this->confirmablePassword = '';
        }

        $this->showPasswordConfirmation = false;
        $method = $this->afterPasswordConfirmed;
        $this->afterPasswordConfirmed = null;

        if ($method === null || ! in_array($method, $this->passwordProtectedMethods(), true)) {
            return;
        }

        $callback = [$this, $method];

        if (is_callable($callback)) {
            app()->call($callback);
        }
    }

    /**
     * The modal closed by Esc or the scrim: drop a typed password, so it never travels
     * back in the component snapshot.
     */
    public function updatedShowPasswordConfirmation(bool $open): void
    {
        if (! $open) {
            $this->cancelPasswordConfirmation();
        }
    }

    public function cancelPasswordConfirmation(): void
    {
        $this->showPasswordConfirmation = false;
        $this->confirmablePassword = '';
        $this->afterPasswordConfirmed = null;
        $this->resetErrorBag(['confirm_password', 'current_password']);
    }

    /**
     * The methods that require a recent password confirmation.
     *
     * @return list<string>
     */
    abstract protected function passwordProtectedMethods(): array;

    /**
     * True when the password was confirmed recently. Otherwise opens the modal, remembers
     * $method to run after it, and returns false.
     */
    protected function confirmPasswordThen(string $method): bool
    {
        if ($this->passwordRecentlyConfirmed()) {
            return true;
        }

        abort_unless(in_array($method, $this->passwordProtectedMethods(), true), 500, 'Not a password-protected method.');

        $this->afterPasswordConfirmed = $method;
        $this->confirmablePassword = '';
        $this->showPasswordConfirmation = true;

        return false;
    }

    /**
     * For a step reached only after confirmPasswordThen() (e.g. submitting a form the
     * prompt guarded): refuses when the confirmation has expired or was skipped.
     */
    protected function ensurePasswordConfirmed(): void
    {
        abort_unless($this->passwordRecentlyConfirmed(), 423, __('Confirm your password first.'));
    }
}
