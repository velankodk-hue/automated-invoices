<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Source;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    /**
     * Hashed once per test run, because bcrypt is deliberately slow.
     */
    private static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): self
    {
        return $this->state(fn (): array => [
            'email_verified_at' => null,
        ]);
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    /**
     * @param  Role|string  $role  a built-in role or the name of a custom one
     */
    public function withRole(Role|string $role): self
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            $user->syncRoles([$role instanceof Role ? $role->value : $role]);
        });
    }

    public function withTwoFactor(): self
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => encrypt(app(TwoFactorAuthenticationProvider::class)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt((string) json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * The service user of $source, which owns its MCP tokens.
     */
    public function serviceFor(Source $source): self
    {
        return $this->state(fn (): array => [
            'name' => $source->key.'-scheduler',
            'email' => $source->key.'-scheduler@service.invalid',
            'service_source_id' => $source->id,
        ]);
    }
}
