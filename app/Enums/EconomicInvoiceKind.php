<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Which e-conomic invoice list an indexed invoice came from.
 */
enum EconomicInvoiceKind: string
{
    use HasValues;

    case Draft = 'draft';
    case Booked = 'booked';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft invoice'),
            self::Booked => __('Booked invoice'),
        };
    }
}
