<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/**
 * A user holding $role, with two-factor already on so admin roles aren't sent to
 * the two-factor setup. Seeds the roles first (the seeder is idempotent).
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(App\Enums\Role|string $role, array $attributes = [], bool $twoFactor = true): App\Models\User
{
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();

    $factory = App\Models\User::factory()->withRole($role);

    return ($twoFactor ? $factory->withTwoFactor() : $factory)->create($attributes);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function superAdmin(array $attributes = []): App\Models\User
{
    return userWithRole(App\Enums\Role::SuperAdmin, $attributes);
}
