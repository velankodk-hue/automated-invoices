<?php

declare(strict_types=1);

namespace App\Actions\Geo;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Jobs\ReResolveItemsJob;
use App\Models\PlaceAlias;
use App\Models\User;
use App\Services\Geo\AffectedItems;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Switches an alias off ("Delete" in the UI) or back on. An inactive alias is ignored by the
 * resolver but kept, so the seeder never adds it again and it can be reactivated.
 */
final readonly class SetPlaceAliasActive
{
    /**
     * @return int the number of hires queued for resolving again
     */
    public function handle(User $actor, PlaceAlias $alias, bool $active): int
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        if ($alias->is_active === $active) {
            return 0;
        }

        DB::transaction(function () use ($actor, $alias, $active): void {
            $alias->forceFill(['is_active' => $active])->save();

            Audit::record(AuditEvent::PlaceAliasChanged, $alias, [
                'action' => $active ? 'reactivated' : 'deactivated',
                'alias' => $alias->alias_normalized,
                'country' => $alias->country_code,
            ], $actor);
        });

        return ReResolveItemsJob::dispatchFor(AffectedItems::forAlias($alias->alias_normalized));
    }
}
