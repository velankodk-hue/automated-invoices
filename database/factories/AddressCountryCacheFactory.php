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
        $address = fake()->streetAddress().', Copenhagen, Denmark, 1050';

        return [
            'address_hash' => AddressHash::of($address),
            'normalized_address' => AddressHash::normalize($address),
            'country_code' => 'DK',
            'source' => CountrySource::Rule,
            'confidence' => 100,
        ];
    }
}
