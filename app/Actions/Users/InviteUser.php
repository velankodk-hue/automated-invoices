<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Enums\Locale;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

final readonly class InviteUser
{
    public function __construct(private SendInvitation $sendInvitation) {}

    /**
     * The new user has no usable password until they follow the invitation link.
     *
     * @param  array<string, mixed>  $input  name, email, role, locale
     *
     * @throws ValidationException
     */
    public function handle(User $actor, array $input): User
    {
        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower(trim($input['email']));
        }

        /** @var array{name: string, email: string, role: string, locale: string} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'locale' => ['required', Rule::enum(Locale::class)],
        ])->validate();

        $role = RoleModel::query()->where('guard_name', 'web')->where('name', $validated['role'])->firstOrFail();
        RoleAssignment::ensureCanAssign($actor, $role);

        $user = DB::transaction(function () use ($validated, $role): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'locale' => $validated['locale'],
                'password' => Str::password(64),
            ]);
            $user->syncRoles([$role]);

            return $user;
        });

        Audit::record(AuditEvent::UserInvited, $user, ['role' => $role->name], $actor);

        $this->sendInvitation->handle($user, $actor);

        return $user;
    }
}
