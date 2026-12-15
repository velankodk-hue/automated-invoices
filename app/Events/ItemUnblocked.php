<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\BillableItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The engine cleared an item's last blocker. Fired after commit.
 */
final readonly class ItemUnblocked implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public BillableItem $item) {}
}
