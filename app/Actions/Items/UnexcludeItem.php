<?php

declare(strict_types=1);

namespace App\Actions\Items;

use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Models\BillableItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Includes a hire a person excluded again, then checks it. A hire excluded with its client is
 * included again by switching the client's flag off, never here.
 */
final readonly class UnexcludeItem
{
    public function __construct(private BlockerEngine $engine) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $actor, BillableItem $item): void
    {
        Gate::forUser($actor)->authorize(Permission::ItemsExclude->value);

        DB::transaction(function () use ($actor, $item): void {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ItemStatus::Excluded || $locked->exclusion_kind !== ExclusionKind::Manual) {
                throw ValidationException::withMessages(['item' => __('Only a hire excluded by a person can be included again here.')]);
            }

            $reason = $locked->excluded_reason;
            $locked->transitionTo(ItemStatus::Received, self::cleared());

            Audit::record(AuditEvent::ItemUnexcluded, $locked, ['hire' => $locked->external_ref, 'reason' => $reason], $actor);
        });

        // Including is no retry: a hire that failed before goes back to failed, for Retry.
        $this->engine->evaluate([$item->id]);
        $item->refresh();
    }

    /**
     * @return array<string, null>
     */
    public static function cleared(): array
    {
        return ['excluded_at' => null, 'excluded_by' => null, 'excluded_reason' => null, 'exclusion_kind' => null];
    }
}
