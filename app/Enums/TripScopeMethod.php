<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Where an item's trip scope came from (billable_items.trip_scope_method): its own
 * addresses, or the source's city when none of them resolved.
 */
enum TripScopeMethod: string
{
    use HasValues;

    case Locations = 'locations';
    case CityFallback = 'city_fallback';

    public function label(): string
    {
        return match ($this) {
            self::Locations => __('Addresses'),
            self::CityFallback => __('City fallback'),
        };
    }
}
