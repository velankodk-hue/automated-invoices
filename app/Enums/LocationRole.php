<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * A location's place in the route (item_locations.role).
 */
enum LocationRole: string
{
    use HasValues;

    case Pickup = 'pickup';
    case Stop = 'stop';
    case Dropoff = 'dropoff';

    public function label(): string
    {
        return match ($this) {
            self::Pickup => __('Pickup'),
            self::Stop => __('Stop'),
            self::Dropoff => __('Drop-off'),
        };
    }
}
