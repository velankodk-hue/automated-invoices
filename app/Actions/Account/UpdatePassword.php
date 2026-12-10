<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use App\Support\PasswordAttempts;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final readonly class UpdatePassword
{
    public function __construct(private PasswordAttempts $passwordAttempts) {}

    /**
     * Other sessions end on their next request (AuthenticateSession on the app routes
     * sees the new password hash), and remember-me cookies stop working.
     *
     * @param  array<string, mixed>  $input  current_password, password, password_confirmation
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): void
    {
        $this->passwordAttempts->ensureNotLocked($user);

        $validator = Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        if ($validator->fails()) {
            if ($validator->errors()->has('current_password')) {
                $this->passwordAttempts->failed($user);
            }

            throw new ValidationException($validator);
        }

        $this->passwordAttempts->passed($user);

        /** @var array{password: string} $validated */
        $validated = $validator->validated();

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();
    }
}
