<?php

declare(strict_types=1);

namespace App\Actions\Items;

use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Models\BillableItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The real recipient of an ad hoc hire (it is invoiced to the shared ad hoc customer). The
 * name is required; the address is optional, as e-conomic only needs the name.
 */
final readonly class SetAdhocRecipient
{
    public function __construct(private BlockerEngine $engine) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $actor, BillableItem $item, string $name, ?string $address): void
    {
        Gate::forUser($actor)->authorize(Permission::ItemsEdit->value);

        $name = trim($name);
        $address = $address === null || trim($address) === '' ? null : trim($address);
        Validator::make(['recipient_name' => $name, 'recipient_address' => $address], [
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_address' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        DB::transaction(function () use ($actor, $item, $name, $address): void {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->hasDraft()) {
                throw ValidationException::withMessages(['recipient_name' => __('The draft exists already, so the recipient can\'t change here.')]);
            }

            if (! $locked->sourceClient->is_adhoc) {
                throw ValidationException::withMessages(['recipient_name' => __('Only a hire for an ad hoc client has its own recipient.')]);
            }

            $old = ['recipient_name' => $locked->recipient_name, 'recipient_address' => $locked->recipient_address];
            $locked->forceFill(['recipient_name' => $name, 'recipient_address' => $address])->save();

            Audit::record(AuditEvent::AdhocRecipientSet, $locked, [
                'old' => $old,
                'new' => ['recipient_name' => $name, 'recipient_address' => $address],
            ], $actor);
        });

        $this->engine->evaluate([$item->id], allowRequeue: true);
        $item->refresh();
    }
}
