<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\BillableItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An item has no blockers and waits for its draft. Phase 8 listens and dispatches the draft job. Fired after commit.
 */
final readonly class ItemQueued implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public BillableItem $item) {}
}
