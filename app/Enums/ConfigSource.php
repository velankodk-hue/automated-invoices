<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Where a value on the invoice came from: the e-conomic customer's own setting, or the
 * invoicing default because the customer has none.
 */
enum ConfigSource: string
{
    use HasValues;

    case Customer = 'customer';
    case Default = 'default';

    public function label(): string
    {
        return match ($this) {
            self::Customer => __('From the customer'),
            self::Default => __('Invoicing default'),
        };
    }
}
