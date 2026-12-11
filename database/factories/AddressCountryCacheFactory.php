<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CountrySource;
use App\Models\AddressCountryCache;
use App\Support\AddressHash;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AddressCountryCache>
 */
final class AddressCountryCacheFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'normalized_address' => AddressHash::normalize(fake()->streetAddress().', Copenhagen, Denmark, 1050'),
            'address_hash' => fn (array $attributes): string => AddressHash::of($attributes['normalized_address']),
            'country_code' => 'DK',
            'source' => CountrySource::Rule,
            'confidence' => 100,
        ];
    }
}
