<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Where a cached address country came from (address_country_cache.source).
 */
enum CountrySource: string
{
    use HasValues;

    case Rule = 'rule';
    case CityFallback = 'city_fallback';
    case Geocoder = 'geocoder';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Rule => __('Rule'),
            self::CityFallback => __('City fallback'),
            self::Geocoder => __('Geocoder'),
            self::Manual => __('Chosen manually'),
        };
    }
}
