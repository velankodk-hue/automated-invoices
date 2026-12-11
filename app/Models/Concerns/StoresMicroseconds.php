<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * Saves datetimes with microseconds (the columns are datetime(6)), so rows written in the
 * same second keep their order. A method, not $dateFormat: a trait can't redeclare a
 * property the parent class already defines with another default.
 */
trait StoresMicroseconds
{
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }
}
