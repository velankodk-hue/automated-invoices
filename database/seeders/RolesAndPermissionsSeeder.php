<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Safe to run any number of times, in production too. Permissions always match the
 * Permission enum. Built-in roles are created when missing; billing and viewer get
 * their default permissions only then, so re-running never undoes an admin's edits.
 */
final class RolesAndPermissionsSeeder extends Seeder
{
    private const string GUARD = 'web';

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => self::GUARD]);
        }

        PermissionModel::query()
            ->where('guard_name', self::GUARD)
            ->whereNotIn('name', Permission::values())
            ->get()
            ->each(fn (PermissionModel $stale): ?bool => $stale->delete());

        foreach (Role::cases() as $role) {
            $model = RoleModel::query()->firstOrCreate(['name' => $role->value, 'guard_name' => self::GUARD]);

            if ($model->wasRecentlyCreated) {
                $model->syncPermissions(array_map(fn (Permission $permission): string => $permission->value, $role->defaultPermissions()));
            }
        }

        $registrar->forgetCachedPermissions();
    }
}
