<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Pages\Clients;
use App\Livewire\Pages\Hires;
use App\Livewire\Pages\Imports;
use App\Livewire\Pages\Invoices;
use App\Livewire\Pages\PaymentLinks;
use App\Livewire\Pages\Settings;
use App\Livewire\Settings\ActivityLog;
use App\Livewire\Settings\ApiLogs;
use App\Livewire\Settings\EconomicConnection;
use App\Livewire\Settings\InvoicingDefaults;
use App\Livewire\Settings\Roles;
use App\Livewire\Settings\Security;
use App\Livewire\Settings\Users;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

/** A custom role with no permissions at all. */
const NOBODY = 'nobody';

/*
 * route => [Livewire page, roles that may open it]. "nobody" holds no permissions.
 */
dataset('protected pages', [
    'dashboard' => ['dashboard', null, ['super-admin', 'billing', 'viewer', NOBODY]],
    'hires' => ['hires', Hires::class, ['super-admin', 'billing', 'viewer']],
    'invoices' => ['invoices', Invoices::class, ['super-admin', 'billing', 'viewer']],
    'clients' => ['clients', Clients::class, ['super-admin', 'billing']],
    'payment links' => ['payment-links', PaymentLinks::class, ['super-admin', 'billing']],
    'imports' => ['imports', Imports::class, ['super-admin', 'billing', 'viewer']],
    // Billing resolves product blockers, so it opens Settings → Addresses (only that tab).
    'settings' => ['settings', Settings::class, ['super-admin', 'billing']],
    'account' => ['account', null, ['super-admin', 'billing', 'viewer', NOBODY]],
]);

dataset('roles', ['super-admin', 'billing', 'viewer', NOBODY]);

function signInAs(string $role): User
{
    if ($role === NOBODY) {
        (new Database\Seeders\RolesAndPermissionsSeeder)->run();
        RoleModel::query()->firstOrCreate(['name' => NOBODY, 'guard_name' => 'web']);
    }

    $user = userWithRole($role);
    test()->actingAs($user);

    return $user;
}

it('allows each page only to the roles that hold its permission', function (string $route, ?string $component, array $allowed, string $role): void {
    signInAs($role);

    $response = $this->get(route($route));

    if (in_array($role, $allowed, true)) {
        $response->assertOk();
    } else {
        $response->assertForbidden()->assertSee(__("You don't have access to this page"));
    }
})->with('protected pages')->with('roles');

it('refuses the Livewire page component itself without the permission', function (string $component): void {
    Livewire::actingAs(signInAs(NOBODY))->test($component)->assertForbidden();
})->with([Hires::class, Invoices::class, Clients::class, PaymentLinks::class, Imports::class, Settings::class]);

it('shows only the sidebar items the role may open', function (string $role, array $visible, array $hidden): void {
    signInAs($role);

    $response = $this->get(route('account'))->assertOk();

    foreach ($visible as $routeName) {
        $response->assertSee('href="'.route($routeName).'"', escape: false);
    }
    foreach ($hidden as $routeName) {
        $response->assertDontSee('href="'.route($routeName).'"', escape: false);
    }
})->with([
    'super admin' => ['super-admin', ['dashboard', 'hires', 'invoices', 'clients', 'payment-links', 'imports', 'settings'], []],
    'billing' => ['billing', ['dashboard', 'hires', 'invoices', 'clients', 'payment-links', 'imports', 'settings'], []],
    'viewer' => ['viewer', ['dashboard', 'hires', 'invoices', 'imports'], ['clients', 'payment-links', 'settings']],
    'no permissions' => [NOBODY, ['dashboard'], ['hires', 'invoices', 'clients', 'payment-links', 'imports', 'settings']],
]);

it('lets a super admin through every check without permission rows', function (): void {
    $admin = superAdmin();

    expect($admin->permissions)->toBeEmpty()
        ->and($admin->getAllPermissions())->toBeEmpty();

    foreach (Permission::cases() as $permission) {
        expect(Gate::forUser($admin)->allows($permission->value))->toBeTrue();
    }

    expect(Gate::forUser($admin)->allows('viewSettings'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue();
});

it('opens Horizon only to super admins', function (string $role, bool $allowed): void {
    expect(Gate::forUser(signInAs($role))->allows('viewHorizon'))->toBe($allowed);
})->with([['super-admin', true], ['billing', false], ['viewer', false]]);

it('refuses the Users & roles screens without users.manage', function (string $component, string $role): void {
    Livewire::actingAs(signInAs($role))->test($component)->assertForbidden();
})->with([Users::class, Roles::class, Security::class])->with(['billing', 'viewer', NOBODY]);

it('refuses the e-conomic settings screens without settings.manage', function (string $component, string $role): void {
    if ($role === 'user-admin') {
        (new Database\Seeders\RolesAndPermissionsSeeder)->run();
        RoleModel::query()->firstOrCreate(['name' => 'user-admin', 'guard_name' => 'web'])->syncPermissions([Permission::UsersManage->value]);
    }

    Livewire::actingAs(signInAs($role))->test($component)->assertForbidden();
})->with([EconomicConnection::class, InvoicingDefaults::class, ApiLogs::class, ActivityLog::class])->with(['billing', 'viewer', 'user-admin']);

it('shows the Users & roles tab only with users.manage', function (): void {
    $role = RoleModel::query()->firstOrCreate(['name' => 'user-admin', 'guard_name' => 'web']);
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();
    $role->syncPermissions([Permission::UsersManage->value]);
    $user = userWithRole('user-admin');

    Livewire::actingAs($user)->test(Settings::class)
        ->assertSet('tab', 'users')
        ->assertSee(__('Users & roles'))
        ->assertDontSee(__('Invoicing defaults'));
});

/*
 * Every Livewire action re-checks: a user who loses users.manage while the page is
 * open gets 403 on their next click.
 */
it('refuses Users & roles actions once users.manage is gone', function (string $component, string $method, array $set): void {
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();
    $role = RoleModel::query()->firstOrCreate(['name' => 'user-admin', 'guard_name' => 'web']);
    $role->syncPermissions([Permission::UsersManage->value, Permission::ItemsView->value, Permission::InvoicesView->value]);
    $actor = userWithRole('user-admin');
    $target = userWithRole(Role::Viewer);

    $test = Livewire::actingAs($actor)->test($component);
    if ($component === Users::class) {
        $test->call('openUser', $target->id);
    }

    $role->syncPermissions([]);
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $actor->unsetRelation('roles')->unsetRelation('permissions');

    foreach ($set as $property => $value) {
        $test->set($property, $value);
    }

    $test->call($method)->assertForbidden();
})->with([
    'invite' => [Users::class, 'invite', ['inviteName' => 'New', 'inviteEmail' => 'new@example.com']],
    'change role' => [Users::class, 'changeRole', ['sheetRole' => 'billing']],
    'deactivate' => [Users::class, 'deactivate', []],
    'reactivate' => [Users::class, 'reactivate', []],
    'resend invite' => [Users::class, 'resendInvitation', []],
    'reset two-factor' => [Users::class, 'resetTwoFactor', []],
    'save matrix' => [Roles::class, 'save', []],
    'create role' => [Roles::class, 'createRole', ['newRoleName' => 'bookkeeper']],
]);

it('keeps the Security sub-tab for super admins, even from admins who manage users', function (): void {
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();
    $role = RoleModel::query()->create(['name' => 'user-admin', 'guard_name' => 'web']);
    $role->syncPermissions([Permission::UsersManage->value, Permission::SettingsManage->value]);

    Livewire::actingAs(userWithRole('user-admin'))->test(Security::class)->assertForbidden();
    Livewire::actingAs(superAdmin())->test(Security::class)->assertOk();
});
