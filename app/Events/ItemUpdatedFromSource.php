<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\BillableItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A known item changed in its source before a draft existed, and its fields were
 * refreshed. Fired after commit; phase 7 re-checks its blockers.
 */
final readonly class ItemUpdatedFromSource implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public BillableItem $item) {}
}
