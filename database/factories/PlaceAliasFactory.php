<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PlaceAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaceAlias>
 */
final class PlaceAliasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'alias_normalized' => fake()->unique()->lexify('place-?????'),
            'country_code' => 'DK',
        ];
    }
}
