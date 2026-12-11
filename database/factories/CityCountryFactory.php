<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CityCountry;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CityCountry>
 */
final class CityCountryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'city_normalized' => fake()->unique()->lexify('city-?????'),
            'country_code' => 'DK',
        ];
    }
}
