<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\BillableItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new item arrived from a source. Fired after the ingest transaction commits; phase 7
 * re-checks its blockers.
 */
final readonly class ItemIngested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public BillableItem $item) {}
}
