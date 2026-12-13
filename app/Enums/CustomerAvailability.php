<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Whether an e-conomic customer can be invoiced, as cached by EconomicReferenceData::customerAvailability().
 */
enum CustomerAvailability: string
{
    use HasValues;

    case Active = 'active';
    case Barred = 'barred';
    case Missing = 'missing';
}
