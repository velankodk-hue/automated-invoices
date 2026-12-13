<?php

declare(strict_types=1);

use App\Actions\Roles\CreateRole;
use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\UpdateRolePermissions;
use App\Actions\Settings\UpdateSecuritySettings;
use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\DeactivateUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResetTwoFactor;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Settings\Roles;
use App\Livewire\Settings\Users;
use App\Models\User;
use App\Settings\SecuritySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role as RoleModel;

function roleModel(string $name): RoleModel
{
    return RoleModel::query()->where('name', $name)->firstOrFail();
}

/** An administrator who is not a super admin: billing plus users.manage. */
function userAdmin(): User
{
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();
    $role = RoleModel::query()->firstOrCreate(['name' => 'user-admin', 'guard_name' => 'web']);
    $role->syncPermissions([...Role::Billing->defaultPermissions(), Permission::UsersManage]);

    return userWithRole('user-admin');
}

function lastAudit(AuditEvent $event): ?Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->first();
}

describe('the last active super admin', function (): void {
    it('cannot be demoted', function (): void {
        $admin = superAdmin();

        app(ChangeUserRole::class)->handle($admin, $admin, Role::Billing->value);
    })->throws(ValidationException::class, "You can't remove the last active super admin.");

    it('cannot be deactivated', function (): void {
        $admin = superAdmin();
        $other = superAdmin();
        app(DeactivateUser::class)->handle($admin, $other);

        app(DeactivateUser::class)->handle($other, $admin);
    })->throws(ValidationException::class, "You can't remove the last active super admin.");

    it('cannot be deleted', function (): void {
        superAdmin()->delete();
    })->throws(ValidationException::class);

    it('can be demoted once another active super admin exists', function (): void {
        $admin = superAdmin();
        superAdmin();

        app(ChangeUserRole::class)->handle($admin, $admin, Role::Billing->value);

        expect($admin->fresh()?->isSuperAdmin())->toBeFalse()
            ->and(lastAudit(AuditEvent::RoleChanged)?->properties?->all())->toEqualCanonicalizing(['from' => 'super-admin', 'to' => 'billing']);
    });

    it('does not count a deactivated super admin', function (): void {
        $admin = superAdmin();
        superAdmin(['is_active' => false]);

        app(ChangeUserRole::class)->handle($admin, $admin, Role::Viewer->value);
    })->throws(ValidationException::class);
});

describe('privilege escalation', function (): void {
    it('stops a non-super-admin from making someone a super admin', function (): void {
        app(ChangeUserRole::class)->handle(userAdmin(), userWithRole(Role::Viewer), Role::SuperAdmin->value);
    })->throws(ValidationException::class, 'Only a super admin can make someone a super admin.');

    it('stops a non-super-admin from changing a super admin', function (): void {
        superAdmin();
        app(ChangeUserRole::class)->handle(userAdmin(), superAdmin(), Role::Viewer->value);
    })->throws(ValidationException::class, 'Only a super admin can change another super admin.');

    it('stops granting a permission the admin does not hold', function (): void {
        app(UpdateRolePermissions::class)->handle(userAdmin(), roleModel('viewer'), [Permission::SettingsManage->value]);
    })->throws(ValidationException::class, "You can't grant a permission you don't have.");

    it('stops assigning a role with more permissions than the admin holds', function (): void {
        $admin = userAdmin();
        $powerful = app(CreateRole::class)->handle(superAdmin(), 'power');
        $powerful->syncPermissions([Permission::SettingsManage->value]);

        app(ChangeUserRole::class)->handle($admin, userWithRole(Role::Viewer), 'power');
    })->throws(ValidationException::class, "You can't grant a permission you don't have.");

    it('lets an admin grant permissions they hold', function (): void {
        $role = app(UpdateRolePermissions::class)->handle(userAdmin(), roleModel('viewer'), [
            Permission::ItemsView->value, Permission::InvoicesView->value, Permission::ItemsEdit->value,
        ]);

        expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(['invoices.view', 'items.edit', 'items.view'])
            ->and(lastAudit(AuditEvent::RolePermissionsChanged)?->properties?->all())->toEqualCanonicalizing(['added' => ['items.edit'], 'removed' => []]);
    });

    it('refuses to edit the super admin role', function (): void {
        app(UpdateRolePermissions::class)->handle(superAdmin(), roleModel('super-admin'), []);
    })->throws(ValidationException::class);

    it('refuses unknown permissions', function (): void {
        app(UpdateRolePermissions::class)->handle(superAdmin(), roleModel('viewer'), ['everything']);
    })->throws(ValidationException::class);
});

describe('user actions', function (): void {
    it('deactivates a user, ends their sessions and logs it', function (): void {
        $admin = superAdmin();
        $user = userWithRole(Role::Billing);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        app(DeactivateUser::class)->handle($admin, $user);

        expect($user->fresh()?->is_active)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(lastAudit(AuditEvent::UserDeactivated)?->causer_id)->toBe($admin->id);

        app(ReactivateUser::class)->handle($admin, $user);
        expect($user->fresh()?->is_active)->toBeTrue()
            ->and(lastAudit(AuditEvent::UserReactivated))->not->toBeNull();
    });

    it('does not let users deactivate themselves', function (): void {
        $admin = superAdmin();
        superAdmin();

        app(DeactivateUser::class)->handle($admin, $admin);
    })->throws(ValidationException::class, "You can't deactivate your own account.");

    it('resets two-factor', function (): void {
        $user = userWithRole(Role::Billing);

        app(ResetTwoFactor::class)->handle(superAdmin(), $user);

        expect($user->fresh()?->hasTwoFactorEnabled())->toBeFalse()
            ->and($user->fresh()?->two_factor_secret)->toBeNull()
            ->and(lastAudit(AuditEvent::TwoFactorReset)?->subject_id)->toBe($user->id);
    });
});

describe('roles', function (): void {
    it('creates a custom role with a slug name and deletes it while unused', function (): void {
        $role = app(CreateRole::class)->handle(superAdmin(), 'Book Keeper');

        expect($role->name)->toBe('book-keeper');

        app(DeleteRole::class)->handle(superAdmin(), $role);

        expect(RoleModel::query()->where('name', 'book-keeper')->exists())->toBeFalse();
    });

    it('refuses a duplicate role name', function (): void {
        superAdmin();
        app(CreateRole::class)->handle(superAdmin(), 'Billing');
    })->throws(ValidationException::class);

    it('keeps built-in roles and roles that are in use', function (string $name): void {
        if ($name === 'in-use') {
            app(CreateRole::class)->handle(superAdmin(), 'in-use');
            userWithRole('in-use');
        } else {
            superAdmin();
        }

        app(DeleteRole::class)->handle(superAdmin(), roleModel($name));
    })->with(['super-admin', 'billing', 'viewer', 'in-use'])->throws(ValidationException::class);

    it('saves the permission matrix from the screen', function (): void {
        Livewire::actingAs(superAdmin())->test(Roles::class)
            ->set('matrix.viewer', [Permission::ItemsView->value])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        expect(roleModel('viewer')->permissions->pluck('name')->all())->toBe(['items.view']);
    });
});

describe('the Users screen', function (): void {
    it('lists, filters and searches users', function (): void {
        $admin = superAdmin(['name' => 'Ada Admin']);
        userWithRole(Role::Billing, ['name' => 'Bo Billing']);
        userWithRole(Role::Viewer, ['name' => 'Vi Viewer', 'is_active' => false]);

        Livewire::actingAs($admin)->test(Users::class)
            ->assertSee(['Ada Admin', 'Bo Billing', 'Vi Viewer'])
            ->set('roleFilter', 'billing')
            ->assertSee('Bo Billing')->assertDontSee('Vi Viewer')
            ->set('roleFilter', '')
            ->set('statusFilter', 'deactivated')
            ->assertSee('Vi Viewer')->assertDontSee('Bo Billing')
            ->set('statusFilter', 'all')
            ->set('search', 'ada')
            ->assertSee('Ada Admin')->assertDontSee('Bo Billing');
    });

    it('opens a user in the sheet with their recent activity and changes their role', function (): void {
        $admin = superAdmin();
        $user = userWithRole(Role::Viewer, ['name' => 'Vi Viewer']);

        Livewire::actingAs($admin)->test(Users::class)
            ->call('openUser', $user->id)
            ->assertSet('showSheet', true)
            ->assertSet('sheetRole', 'viewer')
            ->set('sheetRole', 'billing')
            ->call('changeRole')
            ->assertHasNoErrors()
            ->assertSee(__('Role changed'));

        expect($user->fresh()?->roleName())->toBe('billing');
    });

    it('shows the last-super-admin error in the sheet instead of failing', function (): void {
        $admin = superAdmin();

        Livewire::actingAs($admin)->test(Users::class)
            ->call('openUser', $admin->id)
            ->set('sheetRole', 'viewer')
            ->call('changeRole')
            ->assertHasErrors('role')
            ->assertSet('sheetRole', 'super-admin');
    });
});

it('saves the two-factor requirement and logs the change', function (): void {
    $admin = superAdmin();
    app(UpdateSecuritySettings::class)->handle($admin, false, 7);

    $audit = lastAudit(AuditEvent::SecuritySettingsChanged);
    expect(app(SecuritySettings::class)->require_two_factor_for_admins)->toBeFalse()
        ->and($audit?->properties?->all())->toEqual(['old' => ['require_two_factor_for_admins' => true], 'new' => ['require_two_factor_for_admins' => false]])
        ->and($audit?->causer_id)->toBe($admin->id);
});

it('lets only super admins change the two-factor requirement', function (): void {
    $admin = userWithRole(Role::Billing);
    RoleModel::findByName(Role::Billing->value)->givePermissionTo(Permission::UsersManage->value);

    expect(fn () => app(UpdateSecuritySettings::class)->handle($admin->fresh() ?? $admin, false, 7))->toThrow(AuthorizationException::class);
    expect(app(SecuritySettings::class)->require_two_factor_for_admins)->toBeTrue();

    Livewire::withQueryParams(['tab' => 'users', 'section' => 'security'])
        ->actingAs($admin->fresh() ?? $admin)
        ->test(App\Livewire\Pages\Settings::class)
        ->assertSet('section', 'users');
});

describe('review hardening', function (): void {
    it('stops a non-super admin from acting on a super admin', function (string $action): void {
        $target = superAdmin();
        superAdmin();

        app($action)->handle(userAdmin(), $target);
    })->with([ReactivateUser::class, ResetTwoFactor::class, DeactivateUser::class])->throws(ValidationException::class, 'Only a super admin can change another super admin.');

    it('stops a non-super admin from managing someone with more access', function (): void {
        $admin = userAdmin();
        $settingsRole = RoleModel::query()->create(['name' => 'settings-admin', 'guard_name' => 'web']);
        $settingsRole->syncPermissions([Permission::SettingsManage->value]);

        app(DeactivateUser::class)->handle($admin, userWithRole('settings-admin'));
    })->throws(ValidationException::class, 'You can only manage people whose access you have yourself.');

    it('hides actions the admin may not take on a super admin', function (): void {
        $target = superAdmin(['name' => 'Sam Super']);

        Livewire::actingAs(userAdmin())->test(Users::class)
            ->call('openUser', $target->id)
            ->assertDontSeeHtml('wire:submit="changeRole"')
            ->assertDontSeeHtml("\$set('confirmResetTwoFactor', true)")
            ->assertDontSeeHtml("\$set('confirmDeactivate', true)")
            ->assertSee(__("Your role doesn't allow changing this user."));
    });

    it('ignores an unknown role in the URL filter', function (): void {
        Livewire::withQueryParams(['role' => 'no-such-role'])
            ->actingAs(superAdmin())
            ->test(Users::class)
            ->assertOk()
            ->assertSee(__('No users match'));
    });

    it('leaves no uncommitted permissions in the cache when a matrix save fails', function (): void {
        $admin = userAdmin();
        $billingUser = userWithRole(Role::Billing);
        $extra = RoleModel::query()->create(['name' => 'zz-locked', 'guard_name' => 'web']);

        Livewire::actingAs($admin)->test(Roles::class)
            ->set('matrix.billing', [...array_map(fn (Permission $permission): string => $permission->value, Role::Billing->defaultPermissions()), Permission::UsersManage->value])
            ->set('matrix.zz-locked', [Permission::SettingsManage->value])
            ->call('save')
            ->assertHasErrors();

        expect($billingUser->fresh()?->can(Permission::UsersManage->value))->toBeFalse()
            ->and($extra->fresh()?->permissions)->toHaveCount(0);
    });
});
