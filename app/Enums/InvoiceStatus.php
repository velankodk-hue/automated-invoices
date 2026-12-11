<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Lifecycle of an invoice we create in e-conomic (invoices.status). Booked and sent come later.
 */
enum InvoiceStatus: string
{
    use HasValues;

    case Pending = 'pending';
    case Creating = 'creating';
    case DraftCreated = 'draft_created';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Creating => __('Creating'),
            self::DraftCreated => __('Draft created'),
            self::Failed => __('Failed'),
        };
    }
}
