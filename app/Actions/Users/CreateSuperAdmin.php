<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\ServiceUsers;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

final readonly class CreateSuperAdmin
{
    public function __construct(private RolesAndPermissionsSeeder $seeder) {}

    /**
     * Creates a super admin, or with $promote makes an existing user one (and
     * reactivates them) without touching their password.
     *
     * @param  array{name?: string|null, email?: string|null, password?: string|null}  $input
     *
     * @throws ValidationException
     */
    public function handle(array $input, bool $promote = false): User
    {
        $email = Str::lower(trim((string) ($input['email'] ?? '')));

        if (! RoleModel::query()->where('name', Role::SuperAdmin->value)->exists()) {
            $this->seeder->run();
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing instanceof User) {
            ServiceUsers::ensureHuman($existing, 'email');

            if (! $promote) {
                throw ValidationException::withMessages(['email' => __('A user with this email already exists. Use --promote to make them a super admin.')]);
            }

            DB::transaction(function () use ($existing): void {
                $existing->forceFill(['is_active' => true])->save();
                $existing->syncRoles([Role::SuperAdmin->value]);
                Audit::record(AuditEvent::SuperAdminCreated, $existing, ['promoted' => true]);
            });

            return $existing;
        }

        /** @var array{name: string, email: string, password: string} $validated */
        $validated = Validator::make([...$input, 'email' => $email], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::default()],
        ])->validate();

        $user = DB::transaction(function () use ($validated): User {
            $user = User::query()->create($validated);
            $user->syncRoles([Role::SuperAdmin->value]);

            return $user;
        });

        Audit::record(AuditEvent::SuperAdminCreated, $user, ['promoted' => false]);

        return $user;
    }
}
