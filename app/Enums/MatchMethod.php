<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How a source client was linked to an e-conomic customer (customer_mappings.match_method).
 */
enum MatchMethod: string
{
    use HasValues;

    case AutoExact = 'auto_exact';
    case AdminSelected = 'admin_selected';
    case AdminCreated = 'admin_created';
    case AdhocDefault = 'adhoc_default';

    public function label(): string
    {
        return match ($this) {
            self::AutoExact => __('Automatic (exact match)'),
            self::AdminSelected => __('Selected by an admin'),
            self::AdminCreated => __('Created by an admin'),
            self::AdhocDefault => __('Ad hoc default'),
        };
    }
}
