<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CountrySource;
use App\Enums\ResolutionMethod;
use App\Models\AddressCountryCache;
use App\Models\User;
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
            'method' => ResolutionMethod::CountryName,
            'evidence' => 'denmark',
            'confidence' => 95,
            'resolver_version' => 'factory',
        ];
    }

    /** A staff choice: always wins, never recomputed. */
    public function manual(?User $by = null): self
    {
        return $this->state(fn (): array => [
            'source' => CountrySource::Manual,
            'method' => ResolutionMethod::Manual,
            'evidence' => null,
            'confidence' => 100,
            'resolver_version' => null,
            'resolved_by' => $by?->id,
        ]);
    }
}
