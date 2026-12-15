<?php

declare(strict_types=1);

namespace App\Actions\Items;

use App\Blockers\BlockerEngine;
use App\Enums\Permission;
use App\Jobs\RecheckBlockersJob;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * "Re-check" from the Hires list or sheet. A few hires are checked at once so the screen shows
 * the result; more go to the queue. Never moves a failed hire back to queued (that is Retry).
 */
final readonly class RecheckItems
{
    public const int SYNCHRONOUS_LIMIT = 50;

    public function __construct(private BlockerEngine $engine) {}

    /**
     * @param  list<int>  $itemIds
     * @return bool true when checked now, false when queued
     */
    public function handle(User $actor, array $itemIds): bool
    {
        Gate::forUser($actor)->authorize(Permission::ItemsView->value);

        if (count($itemIds) <= self::SYNCHRONOUS_LIMIT) {
            $this->engine->evaluate($itemIds);

            return true;
        }

        dispatch(RecheckBlockersJob::forItems($itemIds));

        return false;
    }
}
