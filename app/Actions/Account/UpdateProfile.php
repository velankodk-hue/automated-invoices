<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use App\Support\PasswordAttempts;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class UpdateProfile
{
    public function __construct(private PasswordAttempts $passwordAttempts) {}

    /**
     * Changing the email address needs the current password: the email is where
     * password resets go, so a borrowed session must not be able to redirect them.
     *
     * @param  array<string, mixed>  $input  name, email, current_password (when the email changes)
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $input): User
    {
        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower(trim($input['email']));
        }

        $emailChanges = $input['email'] !== Str::lower($user->email);

        if ($emailChanges) {
            $this->passwordAttempts->ensureNotLocked($user);
        }

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => $emailChanges ? ['required', 'string', 'current_password:web'] : ['nullable'],
        ]);

        if ($validator->fails()) {
            if ($emailChanges && $validator->errors()->has('current_password')) {
                $this->passwordAttempts->failed($user);
            }

            throw new ValidationException($validator);
        }

        if ($emailChanges) {
            $this->passwordAttempts->passed($user);
        }

        /** @var array{name: string, email: string} $validated */
        $validated = $validator->validated();

        $user->forceFill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ])->save();

        return $user;
    }
}
