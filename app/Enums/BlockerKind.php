<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Computed blockers come and go with each re-check; raised ones stay until someone clears them.
 */
enum BlockerKind: string
{
    use HasValues;

    case Computed = 'computed';
    case Raised = 'raised';

    public function label(): string
    {
        return match ($this) {
            self::Computed => __('Computed'),
            self::Raised => __('Raised'),
        };
    }
}
