<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Safe to run in production and to run again: roles and permissions, the CDS source and its
 * cities, the Danish postcodes and the place aliases. A test user exists only locally and in tests; production users come from
 * app:create-super-admin and invitations.
 */
final class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CdsSourceSeeder::class,
            CityCountrySeeder::class,
            DanishPostcodeSeeder::class,
            PlaceAliasSeeder::class,
        ]);

        $email = 'test@example.com';

        if (app()->environment(['local', 'testing']) && ! User::query()->where('email', $email)->exists()) {
            User::factory()->create(['name' => 'Test User', 'email' => $email]);
        }
    }
}
