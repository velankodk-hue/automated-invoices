<?php

declare(strict_types=1);

namespace App\Actions\Roles;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

final class UpdateRolePermissions
{
    /**
     * Replaces a role's permissions. Super admin can't be edited (it has everything),
     * and an admin can only grant permissions they hold themselves.
     *
     * @param  array<array-key, mixed>  $permissions  Permission values
     *
     * @throws ValidationException
     */
    public function handle(User $actor, RoleModel $role, array $permissions): RoleModel
    {
        if ($role->name === Role::SuperAdmin->value) {
            throw ValidationException::withMessages(['permissions' => __('Super admin can do everything and cannot be edited.')]);
        }

        /** @var array{permissions: list<string>} $validated */
        $validated = Validator::make(['permissions' => array_values($permissions)], [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(Permission::class)],
        ])->validate();

        $before = $role->permissions->pluck('name')->sort()->values()->all();
        $after = collect($validated['permissions'])->sort()->values()->all();

        RoleAssignment::ensureHoldsAll($actor, array_diff($after, $before));

        // Removing a permission from your own role could lock you out of this screen.
        if (! $actor->isSuperAdmin() && $actor->hasRole($role->name) && ! in_array(Permission::UsersManage->value, $after, true)) {
            throw ValidationException::withMessages(['permissions' => __("You can't remove user management from your own role.")]);
        }

        if ($before === $after) {
            return $role;
        }

        $role->syncPermissions($after);

        Audit::record(AuditEvent::RolePermissionsChanged, $role, [
            'added' => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
        ], $actor);

        return $role;
    }
}
