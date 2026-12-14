<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use App\Support\ServiceUsers;
use App\Support\SuperAdminGuard;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

final class ChangeUserRole
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, User $user, string $roleName): User
    {
        ServiceUsers::ensureHuman($user);

        Validator::make(['role' => $roleName], [
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ])->validate();

        $previous = $user->roleName();
        if ($previous === $roleName) {
            return $user;
        }

        $role = RoleModel::query()->where('guard_name', 'web')->where('name', $roleName)->firstOrFail();
        RoleAssignment::ensureCanManage($actor, $user, 'role');
        RoleAssignment::ensureCanAssign($actor, $role);

        // Always under the guard: whether this demotes a super admin is decided on
        // fresh data inside the transaction, not on the model loaded before it.
        SuperAdminGuard::whileKeepingOne($user, function () use ($user, $role): void {
            $user->syncRoles([$role]);
        }, 'role');

        Audit::record(AuditEvent::RoleChanged, $user, ['from' => $previous, 'to' => $role->name], $actor);

        return $user->refresh();
    }
}
