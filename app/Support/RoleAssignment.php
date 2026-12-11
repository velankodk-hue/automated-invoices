<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Stops privilege escalation: only a super admin hands out super admin, and nobody
 * grants a permission they don't hold themselves.
 */
final class RoleAssignment
{
    /**
     * @throws ValidationException
     */
    public static function ensureCanAssign(User $actor, RoleModel $role, string $errorKey = 'role'): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($role->name === Role::SuperAdmin->value) {
            throw ValidationException::withMessages([$errorKey => __('Only a super admin can make someone a super admin.')]);
        }

        self::ensureHoldsAll($actor, $role->permissions->pluck('name')->all(), $errorKey);
    }

    /**
     * @param  array<array-key, mixed>  $permissions
     *
     * @throws ValidationException
     */
    public static function ensureHoldsAll(User $actor, array $permissions, string $errorKey = 'permissions'): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        foreach ($permissions as $permission) {
            if (is_string($permission) && ! $actor->can($permission)) {
                throw ValidationException::withMessages([$errorKey => __("You can't grant a permission you don't have.")]);
            }
        }
    }

    /**
     * For the UI: whether to offer actions on $target at all.
     */
    public static function canManage(User $actor, User $target): bool
    {
        try {
            self::ensureCanManage($actor, $target);
        } catch (ValidationException) {
            return false;
        }

        return true;
    }

    /**
     * A non-super-admin may only manage people with no more access than their own:
     * never a super admin, and nobody holding a permission the actor lacks.
     *
     * @throws ValidationException
     */
    public static function ensureCanManage(User $actor, User $target, string $errorKey = 'user'): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($target->isSuperAdmin()) {
            throw ValidationException::withMessages([$errorKey => __('Only a super admin can change another super admin.')]);
        }

        foreach ($target->getAllPermissions() as $permission) {
            if (! $actor->can($permission->name)) {
                throw ValidationException::withMessages([$errorKey => __('You can only manage people whose access you have yourself.')]);
            }
        }
    }
}
