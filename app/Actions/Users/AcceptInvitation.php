<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordFacade;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class AcceptInvitation
{
    /**
     * Sets the invitee's first password. The token is checked by the 7-day
     * "invitations" broker and is single use.
     *
     * @param  array<string, mixed>  $input  token, email, password, password_confirmation
     *
     * @throws ValidationException
     */
    public function handle(array $input): User
    {
        /** @var array{token: string, email: string, password: string} $validated */
        $validated = Validator::make($input, [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ])->validate();

        $invalid = ValidationException::withMessages(['email' => __('This invitation link is invalid or has expired. Ask an administrator to send a new one.')]);

        /** @var PasswordBroker $broker */
        $broker = PasswordFacade::broker('invitations');

        // Checked before anything else, so the reply never reveals an account's state
        // to someone without a valid link. An invitation is for a first sign-in only:
        // anyone who already has a password and possibly two-factor uses "Forgot password".
        $invitee = User::query()->where('email', Str::lower($validated['email']))->first();
        if (! $invitee instanceof User || ! $broker->tokenExists($invitee, $validated['token'])) {
            throw $invalid;
        }

        if (! $invitee->is_active) {
            throw ValidationException::withMessages(['email' => __('This account has been deactivated.')]);
        }

        if ($invitee->last_login_at !== null || $invitee->two_factor_secret !== null) {
            $broker->deleteToken($invitee);

            throw $invalid;
        }

        $accepted = null;

        $status = $broker->reset(
            [...$validated, 'email' => Str::lower($validated['email'])],
            function (User $user, string $password) use (&$accepted): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
                $accepted = $user;
            },
        );

        if (! $accepted instanceof User || $status !== PasswordFacade::PASSWORD_RESET) {
            throw $invalid;
        }

        Audit::record(AuditEvent::InvitationAccepted, $accepted, causer: $accepted);

        return $accepted;
    }
}
