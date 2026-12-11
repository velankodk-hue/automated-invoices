<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Blocker groups, in the order the sheet shows them (application-spec §1.7).
 */
enum BlockerGroup: string
{
    use HasValues;

    case System = 'system';
    case Customer = 'customer';
    case Product = 'product';
    case Pricing = 'pricing';
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::System => __('System'),
            self::Customer => __('Customer'),
            self::Product => __('Product'),
            self::Pricing => __('Pricing'),
            self::Amount => __('Amount'),
        };
    }

    /** Position in the sheet: System first, Amount last. */
    public function order(): int
    {
        return match ($this) {
            self::System => 1,
            self::Customer => 2,
            self::Product => 3,
            self::Pricing => 4,
            self::Amount => 5,
        };
    }
}
