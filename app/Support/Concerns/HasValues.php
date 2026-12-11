<?php

declare(strict_types=1);

namespace App\Support\Concerns;

/**
 * For string-backed enums: their values, e.g. to build a CHECK (… IN (…)) constraint.
 */
trait HasValues
{
    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
