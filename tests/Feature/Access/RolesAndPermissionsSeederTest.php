<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * @return array<string, list<string>>
 */
function rolePermissionSnapshot(): array
{
    return RoleModel::query()->with('permissions')->orderBy('name')->get()
        ->mapWithKeys(fn (RoleModel $role): array => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])
        ->all();
}

it('creates exactly the enum permissions and the three roles with their defaults', function (): void {
    (new RolesAndPermissionsSeeder)->run();

    expect(PermissionModel::query()->pluck('name')->sort()->values()->all())->toBe(collect(Permission::values())->sort()->values()->all())
        ->and(rolePermissionSnapshot())->toBe([
            'billing' => collect(Role::Billing->defaultPermissions())->map->value->sort()->values()->all(),
            'super-admin' => [],
            'viewer' => ['invoices.view', 'items.view'],
        ]);
});

it('gives the same result when run twice', function (): void {
    (new RolesAndPermissionsSeeder)->run();
    $first = [rolePermissionSnapshot(), PermissionModel::query()->count(), RoleModel::query()->count()];

    (new RolesAndPermissionsSeeder)->run();

    expect([rolePermissionSnapshot(), PermissionModel::query()->count(), RoleModel::query()->count()])->toBe($first);
});

it('keeps an admin\'s matrix edits and custom roles when run again', function (): void {
    (new RolesAndPermissionsSeeder)->run();
    RoleModel::query()->where('name', 'viewer')->sole()->syncPermissions(['items.view']);
    RoleModel::query()->create(['name' => 'bookkeeper', 'guard_name' => 'web'])->syncPermissions(['invoices.view']);

    (new RolesAndPermissionsSeeder)->run();

    expect(rolePermissionSnapshot())->toMatchArray(['viewer' => ['items.view'], 'bookkeeper' => ['invoices.view']]);
});

it('removes permissions that are no longer in the enum', function (): void {
    PermissionModel::query()->create(['name' => 'hires.delete', 'guard_name' => 'web']);

    (new RolesAndPermissionsSeeder)->run();

    expect(PermissionModel::query()->where('name', 'hires.delete')->exists())->toBeFalse();
});
