<?php

declare(strict_types=1);

namespace App\Actions\Blockers;

use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\BlockerKind;
use App\Enums\BlockerResolution;
use App\Models\ItemBlocker;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A super admin clears a raised blocker (e-conomic's answer, a possible duplicate) with a
 * note. Computed blockers can't be overridden: they clear when the data is fixed.
 */
final readonly class OverrideBlocker
{
    public function __construct(private BlockerEngine $engine) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, ItemBlocker $blocker, string $note): void
    {
        if (! $actor->isSuperAdmin()) {
            throw new AuthorizationException(__('Only a super admin can override a blocker.'));
        }

        $note = trim($note);
        Validator::make(['note' => $note], ['note' => ['required', 'string', 'max:2000']])->validate();

        DB::transaction(function () use ($actor, $blocker, $note): void {
            $locked = ItemBlocker::query()->whereKey($blocker->id)->lockForUpdate()->firstOrFail();

            if ($locked->kind !== BlockerKind::Raised || $locked->resolved_at !== null) {
                throw ValidationException::withMessages(['note' => __('Only an open raised blocker can be overridden.')]);
            }

            $locked->forceFill([
                'resolved_at' => now(),
                'resolved_by' => $actor->id,
                'resolution' => BlockerResolution::Overridden,
                'resolution_note' => $note,
            ])->save();

            Audit::record(AuditEvent::BlockerOverridden, $locked->billableItem, [
                'hire' => $locked->billableItem->external_ref,
                'blocker' => $locked->type->value,
                'note' => $note,
            ], $actor);
        });

        $this->engine->evaluate([$blocker->billable_item_id], allowRequeue: true);
    }
}
