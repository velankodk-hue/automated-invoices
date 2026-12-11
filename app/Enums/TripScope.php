<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Where a trip went, which picks the product: domestic 1008, international 1002 (billable_items.trip_scope).
 */
enum TripScope: string
{
    use HasValues;

    case Domestic = 'domestic';
    case International = 'international';
    case Unresolved = 'unresolved';

    public function label(): string
    {
        return match ($this) {
            self::Domestic => __('Local Denmark'),
            self::International => __('International'),
            self::Unresolved => __('Unresolved'),
        };
    }
}
