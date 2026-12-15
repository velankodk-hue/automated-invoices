<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\BillableItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The engine found open blockers on an item that had none: it is now blocked. Fired after commit.
 */
final readonly class ItemBlocked implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public BillableItem $item) {}
}
