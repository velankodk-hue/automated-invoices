<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * How a blocker was closed (item_blockers.resolution).
 */
enum BlockerResolution: string
{
    use HasValues;

    case Fixed = 'fixed';
    case AutoCleared = 'auto_cleared';
    case Overridden = 'overridden';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => __('Fixed'),
            self::AutoCleared => __('Cleared automatically'),
            self::Overridden => __('Overridden'),
        };
    }
}
