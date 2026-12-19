<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Enums\AuditEvent;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Jobs\CreateDraftInvoiceJob;
use App\Models\BillableItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * "Create drafts now": queues the draft job for queued hires while the safety switch is off
 * (or to hurry them). The job still checks every rule before it sends anything.
 */
final readonly class CreateDraftsNow
{
    /**
     * @param  list<int>|null  $itemIds  null: every queued hire
     * @return int how many hires were queued for a draft
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, ?array $itemIds = null): int
    {
        Gate::forUser($actor)->authorize(Permission::InvoicesRetry->value);

        $items = BillableItem::query()
            ->where('status', ItemStatus::Queued)
            ->when($itemIds !== null, fn ($query) => $query->whereIn('id', $itemIds ?? []))
            ->orderBy('id')
            ->get(['id', 'external_ref']);

        if ($items->isEmpty()) {
            return 0;
        }

        foreach ($items as $item) {
            CreateDraftInvoiceJob::dispatch($item->id, manual: true);
        }

        Audit::record(AuditEvent::DraftsRequested, properties: [
            'count' => $items->count(),
            'hires' => $items->pluck('external_ref')->take(100)->values()->all(),
            'scope' => $itemIds === null ? 'all_queued' : 'selected',
        ], causer: $actor);

        return $items->count();
    }
}
