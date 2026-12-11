<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Which external API a log row belongs to (api_logs.service). Source APIs join later.
 */
enum ApiService: string
{
    use HasValues;

    case Economic = 'economic';
    case Geocoder = 'geocoder';

    public function label(): string
    {
        return match ($this) {
            self::Economic => __('e-conomic'),
            self::Geocoder => __('Geocoder'),
        };
    }
}
