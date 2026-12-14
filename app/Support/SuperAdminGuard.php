<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * There must always be an active super admin, or nobody could manage users again.
 */
final class SuperAdminGuard
{
    /**
     * Call inside a transaction, before demoting, deactivating or deleting $user.
     *
     * Every check first locks the super-admin role row, so concurrent checks run one
     * after another: two admins can't each remove the other, whether by role change
     * (which only writes model_has_roles) or deactivation. $user is re-read under the
     * lock, so a stale model can't slip past.
     *
     * @throws ValidationException
     */
    public static function ensureAnotherActiveSuperAdmin(User $user, string $errorKey = 'user'): void
    {
        RoleModel::query()
            ->where('guard_name', 'web')
            ->where('name', Role::SuperAdmin->value)
            ->lockForUpdate()
            ->first();

        $current = User::query()->whereKey($user->getKey())->first();
        if (! $current instanceof User || ! $current->is_active || ! $current->isSuperAdmin()) {
            return;
        }

        $others = User::query()
            ->humans()
            ->role(Role::SuperAdmin->value)
            ->where('is_active', true)
            ->whereKeyNot($user->getKey())
            ->count();

        if ($others === 0) {
            throw ValidationException::withMessages([
                $errorKey => __("You can't remove the last active super admin."),
            ]);
        }
    }

    /**
     * Runs $callback in a transaction after the check.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    public static function whileKeepingOne(User $user, callable $callback, string $errorKey = 'user'): mixed
    {
        return DB::transaction(function () use ($user, $callback, $errorKey): mixed {
            self::ensureAnotherActiveSuperAdmin($user, $errorKey);

            return $callback();
        });
    }
}
