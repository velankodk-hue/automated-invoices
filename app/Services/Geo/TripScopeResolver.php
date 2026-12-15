<?php

declare(strict_types=1);

namespace App\Services\Geo;

use App\Enums\ResolutionMethod;
use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Models\ItemLocation;
use App\Services\Geo\Data\Resolution;
use App\Services\Geo\Data\TripScopeResult;

/**
 * Domestic only if every real location (pickup, all stops, drop-off) is in Denmark; any
 * location abroad makes it international. Placeholders ("As directed") are ignored. Denmark
 * plus an unresolved stop stays unresolved: the stop could be in Malmö. Only when no real
 * location resolved does the source's city decide (docs/decisions-log.md, Trip scope).
 */
final class TripScopeResolver
{
    public const string DENMARK = 'DK';

    /**
     * @param  iterable<ItemLocation>  $locations
     * @param  array<string, Resolution>  $resolutions  keyed by address hash
     * @param  string|null  $cityCountry  the country of the item's source city, if known
     */
    public function decide(iterable $locations, array $resolutions, ?string $cityCountry): TripScopeResult
    {
        $byLocation = [];
        $real = 0;
        $countries = [];

        foreach ($locations as $location) {
            $resolution = match (true) {
                $location->is_placeholder => Resolution::unresolved(),
                // Chosen for this hire only: the address's own result doesn't apply.
                $location->country_pinned && $location->country_code !== null => Resolution::found($location->country_code, ResolutionMethod::Manual, CountryResolver::CONFIDENCE_MANUAL, null),
                default => $resolutions[$location->address_hash] ?? Resolution::unresolved(),
            };
            $byLocation[$location->id] = $resolution;

            if ($location->is_placeholder) {
                continue;
            }

            $real++;

            if ($resolution->countryCode !== null) {
                $countries[] = $resolution->countryCode;
            }
        }

        if (array_filter($countries, static fn (string $country): bool => $country !== self::DENMARK) !== []) {
            return new TripScopeResult(TripScope::International, TripScopeMethod::Locations, $byLocation);
        }

        if ($countries !== [] && count($countries) === $real) {
            return new TripScopeResult(TripScope::Domestic, TripScopeMethod::Locations, $byLocation);
        }

        if ($countries !== []) {
            return new TripScopeResult(TripScope::Unresolved, null, $byLocation);
        }

        if ($cityCountry === null) {
            return new TripScopeResult(TripScope::Unresolved, null, $byLocation);
        }

        return new TripScopeResult(
            $cityCountry === self::DENMARK ? TripScope::Domestic : TripScope::International,
            TripScopeMethod::CityFallback,
            $byLocation,
        );
    }
}
