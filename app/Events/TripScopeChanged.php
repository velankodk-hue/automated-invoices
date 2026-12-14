<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\TripScope;
use App\Models\BillableItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Resolving countries gave an item a different trip scope than it had. Fired after commit;
 * phase 7 re-checks its blockers (trip_scope_unresolved, the product).
 */
final readonly class TripScopeChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public BillableItem $item,
        public TripScope $from,
        public TripScope $to,
    ) {}
}
