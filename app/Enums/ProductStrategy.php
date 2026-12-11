<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How a source's items get their e-conomic product (sources.product_strategy).
 */
enum ProductStrategy: string
{
    use HasValues;

    case TripScope = 'trip_scope';
    case ServiceTypeMap = 'service_type_map';
    case Fixed = 'fixed';
    case FromSource = 'from_source';

    public function label(): string
    {
        return match ($this) {
            self::TripScope => __('By trip scope'),
            self::ServiceTypeMap => __('By service type'),
            self::Fixed => __('Fixed product'),
            self::FromSource => __('From the source'),
        };
    }
}
