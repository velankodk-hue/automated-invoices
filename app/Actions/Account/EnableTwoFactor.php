<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

/**
 * Starts setup: creates a secret and recovery codes. Two-factor only counts
 * as on after ConfirmTwoFactor.
 */
final readonly class EnableTwoFactor
{
    public function __construct(private EnableTwoFactorAuthentication $enable) {}

    /**
     * A confirmed setup is never replaced: that would swap the secret behind the
     * user's back and lock them out. Only an unconfirmed setup is restarted.
     */
    public function handle(User $user): void
    {
        if ($user->hasTwoFactorEnabled()) {
            return;
        }

        ($this->enable)($user, force: true);
    }
}
