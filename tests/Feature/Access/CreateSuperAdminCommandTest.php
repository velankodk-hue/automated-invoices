<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates a super admin, seeding the roles if needed', function (): void {
    $this->artisan('app:create-super-admin', [
        '--name' => 'Umer Waqas',
        '--email' => 'Umer@Example.com',
        '--password' => 'a-long-password',
    ])->assertSuccessful();

    $user = User::query()->where('email', 'umer@example.com')->sole();

    expect($user->isSuperAdmin())->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('a-long-password', $user->password))->toBeTrue();
});

it('refuses an email that already exists', function (): void {
    $existing = userWithRole(Role::Viewer, ['email' => 'staff@example.com']);

    $this->artisan('app:create-super-admin', ['--email' => 'staff@example.com', '--name' => 'X', '--password' => 'a-long-password'])
        ->assertFailed();

    expect($existing->fresh()?->isSuperAdmin())->toBeFalse();
});

it('promotes and reactivates an existing user with --promote, keeping their password', function (): void {
    $existing = userWithRole(Role::Viewer, ['email' => 'staff@example.com', 'is_active' => false]);
    $password = $existing->password;

    $this->artisan('app:create-super-admin', ['--email' => 'staff@example.com', '--promote' => true])->assertSuccessful();

    $existing->refresh();
    expect($existing->isSuperAdmin())->toBeTrue()
        ->and($existing->roleName())->toBe('super-admin')
        ->and($existing->is_active)->toBeTrue()
        ->and($existing->password)->toBe($password);
});

it('rejects a password that breaks the password rules', function (): void {
    $this->artisan('app:create-super-admin', ['--name' => 'X', '--email' => 'x@example.com', '--password' => 'short'])->assertFailed();

    expect(User::query()->where('email', 'x@example.com')->exists())->toBeFalse();
});
