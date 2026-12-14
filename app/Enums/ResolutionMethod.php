<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How an address's country was found (address_country_cache.method, item_locations.country_method).
 */
enum ResolutionMethod: string
{
    use HasValues;

    case Manual = 'manual';
    case CountryName = 'country_name';
    case PostcodeTown = 'postcode_town';
    case Alias = 'alias';

    public function label(): string
    {
        return match ($this) {
            self::Manual => __('Chosen manually'),
            self::CountryName => __('Country name'),
            self::PostcodeTown => __('Danish postcode and town'),
            self::Alias => __('Place alias'),
        };
    }
}
