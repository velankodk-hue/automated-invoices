<?php

declare(strict_types=1);

namespace App\Actions\Items;

use App\Enums\AuditEvent;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Models\BillableItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A person takes a hire out of invoicing, with a reason. It can be included again later.
 */
final readonly class ExcludeItem
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, BillableItem $item, string $reason): void
    {
        Gate::forUser($actor)->authorize(Permission::ItemsExclude->value);

        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        DB::transaction(function () use ($actor, $item, $reason): void {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(ItemStatus::Excluded)) {
                throw ValidationException::withMessages(['reason' => __('A hire that is :status can\'t be excluded.', ['status' => $locked->status->label()])]);
            }

            $locked->transitionTo(ItemStatus::Excluded, [
                'excluded_at' => now(),
                'excluded_by' => $actor->id,
                'excluded_reason' => $reason,
                'exclusion_kind' => ExclusionKind::Manual,
            ]);

            Audit::record(AuditEvent::ItemExcluded, $locked, ['hire' => $locked->external_ref, 'reason' => $reason], $actor);
            $item->setRawAttributes($locked->getAttributes(), true);
        });
    }
}
