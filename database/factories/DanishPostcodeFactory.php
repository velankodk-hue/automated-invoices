<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DanishPostcode;
use App\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DanishPostcode>
 */
final class DanishPostcodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $town = fake()->city();

        return [
            'postcode' => fake()->unique()->numerify('####'),
            'town' => $town,
            'town_normalized' => TextNormalizer::normalize($town),
        ];
    }
}
