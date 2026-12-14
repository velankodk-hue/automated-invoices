<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ItemIngested;
use App\Events\ItemUpdatedFromSource;
use App\Jobs\ResolveItemCountriesJob;

/**
 * A new or changed item gets its countries and trip scope resolved in the background.
 */
final class QueueCountryResolution
{
    public function handle(ItemIngested|ItemUpdatedFromSource $event): void
    {
        ResolveItemCountriesJob::dispatch($event->item->id);
    }
}
