<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use App\Support\PasswordAttempts;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * The same "recently confirmed password" Fortify's password.confirm route sets,
 * for actions done inside Livewire (two-factor setup).
 */
final readonly class ConfirmPassword
{
    public const string SESSION_KEY = 'auth.password_confirmed_at';

    public function __construct(private PasswordAttempts $passwordAttempts) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, string $password, Session $session): void
    {
        $this->passwordAttempts->ensureNotLocked($user);

        if (! Hash::check($password, $user->password)) {
            $this->passwordAttempts->failed($user);

            throw ValidationException::withMessages(['confirm_password' => __('The password is incorrect.')]);
        }

        $this->passwordAttempts->passed($user);
        $session->put(self::SESSION_KEY, time());
    }

    public static function isRecent(Session $session): bool
    {
        $confirmedAt = $session->get(self::SESSION_KEY, 0);

        return is_int($confirmedAt) && (time() - $confirmedAt) < (int) config('auth.password_timeout', 10800);
    }
}
