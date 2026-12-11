<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * What an invoice line bills (invoice_lines.kind).
 */
enum InvoiceLineKind: string
{
    use HasValues;

    case Item = 'item';
    case MerchantCharge = 'merchant_charge';

    public function label(): string
    {
        return match ($this) {
            self::Item => __('Hire'),
            self::MerchantCharge => __('Merchant charge'),
        };
    }
}
