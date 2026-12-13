<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Carbon\CarbonImmutable;

/**
 * From/to date filters: a Y-m-d value means that day in the display time zone.
 */
trait FiltersByDisplayDate
{
    /**
     * The start of that day in the display time zone, in UTC; null for anything else.
     */
    protected function startOfDisplayDay(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, (string) config('app.display_timezone'));

        return $date instanceof CarbonImmutable ? $date->utc() : null;
    }
}
