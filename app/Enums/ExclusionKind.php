<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Who excluded a hire. Only a person's exclusion can be undone on the hire itself; a client
 * exclusion is undone by switching the client's flag off again.
 */
enum ExclusionKind: string
{
    use HasValues;

    case Manual = 'manual';
    case ClientExcluded = 'client_excluded';

    public function label(): string
    {
        return match ($this) {
            self::Manual => __('Excluded by a person'),
            self::ClientExcluded => __('Client excluded'),
        };
    }
}
