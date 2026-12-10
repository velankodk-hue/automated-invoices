<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Limits wrong "current password" answers per user, so a borrowed session cannot
 * guess the password through the account forms.
 */
final class PasswordAttempts
{
    public const int MAX_ATTEMPTS = 5;

    public const int DECAY_SECONDS = 60;

    /**
     * @throws ValidationException
     */
    public function ensureNotLocked(User $user): void
    {
        $key = $this->key($user);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'current_password' => __('Too many attempts. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }
    }

    public function failed(User $user): void
    {
        RateLimiter::hit($this->key($user), self::DECAY_SECONDS);
    }

    public function passed(User $user): void
    {
        RateLimiter::clear($this->key($user));
    }

    private function key(User $user): string
    {
        return 'current-password:'.$user->getKey();
    }
}
