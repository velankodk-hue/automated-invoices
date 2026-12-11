<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Users\CreateSuperAdmin as CreateSuperAdminAction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates the first super admin (there is no public registration), or promotes
 * an existing user with --promote. Safe to re-run: an existing email is refused.
 */
#[\Illuminate\Console\Attributes\Description('Create a super admin, or promote an existing user with --promote')]
#[\Illuminate\Console\Attributes\Signature('app:create-super-admin
        {--name= : Full name}
        {--email= : Email address (the login)}
        {--password= : Password; prompted for when omitted}
        {--promote : Make an existing user a super admin instead of refusing}')]
final class CreateSuperAdminCommand extends Command
{
    public function handle(CreateSuperAdminAction $createSuperAdmin): int
    {
        $email = $this->stringOption('email') ?? text(__('Email'), required: true);
        $promote = (bool) $this->option('promote');
        $exists = User::query()->where('email', mb_strtolower(trim($email)))->exists();

        $input = ['email' => $email];

        if (! $exists) {
            $input['name'] = $this->stringOption('name') ?? text(__('Name'), required: true);
            $input['password'] = $this->stringOption('password') ?? password(__('Password'), required: true);
        }

        try {
            $user = $createSuperAdmin->handle($input, $promote);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->components->info($exists
            ? __(':email is now a super admin.', ['email' => $user->email])
            : __('Super admin :email created.', ['email' => $user->email]));

        return self::SUCCESS;
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
