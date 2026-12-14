<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

final class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::authenticateUsing($this->authenticate(...));

        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Fortify's default check plus one rule: a deactivated account can't log in,
     * and is told so (only after the password matched, so it reveals nothing to guessers).
     *
     * @throws ValidationException
     */
    private function authenticate(Request $request): ?User
    {
        $user = User::query()->where('email', Str::lower((string) $request->string(Fortify::username())))->first();

        // Service users own MCP tokens only; for them the web login fails like a wrong password.
        if (! $user instanceof User || $user->isServiceUser() || ! Hash::check((string) $request->string('password'), $user->password)) {
            return null;
        }

        if (! $user->is_active) {
            app(LoginRateLimiter::class)->increment($request);

            throw ValidationException::withMessages([
                Fortify::username() => __('This account has been deactivated.'),
            ]);
        }

        return $user;
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (): View => view('auth.login'));
        Fortify::requestPasswordResetLinkView(fn (): View => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request): View => view('auth.reset-password', ['request' => $request]));
        Fortify::twoFactorChallengeView(fn (): View => view('auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn (): View => view('auth.confirm-password'));
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(app(LoginRateLimiter::class)->throttleKeyFor($request)));

        RateLimiter::for('two-factor', function (Request $request): Limit {
            $loginId = $request->session()->get('login.id');

            return Limit::perMinute(5)->by(is_scalar($loginId) ? (string) $loginId : (string) $request->ip());
        });
    }
}
