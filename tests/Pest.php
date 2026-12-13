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

/**
 * Marks the password as just confirmed, as the step-up modal does (ConfirmsPassword).
 */
function confirmPasswordInSession(): void
{
    session()->put(App\Actions\Account\ConfirmPassword::SESSION_KEY, time());
}

/**
 * A raw e-conomic response from tests/Fixtures/economic (real responses from the test company).
 */
function economicFixture(string $name): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/economic/'.$name.'.json');
}

/**
 * @return array<array-key, mixed>
 */
function economicJson(string $name): array
{
    /** @var array<array-key, mixed> */
    return json_decode(economicFixture($name), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A fake e-conomic response with the fixture's body.
 */
function economicResponse(string $fixture, int $status = 200): GuzzleHttp\Promise\PromiseInterface
{
    return Illuminate\Support\Facades\Http::response(economicFixture($fixture), $status, ['Content-Type' => 'application/json']);
}
