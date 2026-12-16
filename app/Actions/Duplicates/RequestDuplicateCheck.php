<?php

declare(strict_types=1);

namespace App\Actions\Duplicates;

use App\Enums\AuditEvent;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Jobs\CheckDuplicateInvoiceJob;
use App\Models\BillableItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * "Check again" from the hire sheet: queues the duplicate check now, inside the window or not.
 * Not once a draft exists or is being created: then the app's own invoice is in e-conomic.
 */
final readonly class RequestDuplicateCheck
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, BillableItem $item): void
    {
        Gate::forUser($actor)->authorize(Permission::ItemsExclude->value);

        if (in_array($item->status, [ItemStatus::CreatingDraft, ItemStatus::DraftCreated], true)) {
            throw ValidationException::withMessages(['duplicate' => __('This hire already has a draft invoice.')]);
        }

        Audit::record(AuditEvent::DuplicateCheckRequested, $item, ['hire' => $item->external_ref], $actor);
        dispatch(new CheckDuplicateInvoiceJob($item->id, manual: true));
    }
}
