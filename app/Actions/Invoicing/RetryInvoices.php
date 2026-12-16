<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Blockers\BlockerEngine;
use App\Blockers\RaisedBlockers;
use App\Enums\AuditEvent;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Jobs\CreateDraftInvoiceJob;
use App\Models\BillableItem;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Retry (invoices.retry): a person sends a failed hire, or one blocked only because e-conomic
 * rejected its draft, round again. The e-conomic rejection is cleared as fixed by them, the
 * rules run with requeue allowed (so retry_required_at goes), and a hire that is queued then
 * gets its draft job at once, whether the safety switch is on or not: a person asked.
 */
final readonly class RetryInvoices
{
    public function __construct(
        private BlockerEngine $engine,
        private RaisedBlockers $raisedBlockers,
    ) {}

    /**
     * @param  list<int>  $itemIds
     * @return list<int> the hires that went back to queued
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, array $itemIds): array
    {
        Gate::forUser($actor)->authorize(Permission::InvoicesRetry->value);

        $items = self::retryable(BillableItem::query()->whereIn('id', $itemIds))->get(['id', 'external_ref', 'status']);

        if ($items->isEmpty()) {
            return [];
        }

        $ids = array_values(array_map(intval(...), $items->pluck('id')->all()));
        $this->raisedBlockers->clear($ids, BlockerType::EconomicRejected, BlockerResolution::Fixed, $actor->id);
        $this->engine->evaluate($ids, allowRequeue: true);

        $queued = array_values(array_map(intval(...), BillableItem::query()->whereIn('id', $ids)->where('status', ItemStatus::Queued)->pluck('id')->all()));

        foreach ($items as $item) {
            Audit::record(AuditEvent::InvoiceRetried, $item, [
                'from' => $item->status->value,
                'queued' => in_array($item->id, $queued, true),
            ], $actor);
        }

        foreach ($queued as $id) {
            CreateDraftInvoiceJob::dispatch($id, manual: true);
        }

        return $queued;
    }

    /**
     * Failed hires, and blocked ones with an open e-conomic rejection.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder<BillableItem>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function retryable($query)
    {
        return $query->where(fn ($scope) => $scope
            ->where('status', ItemStatus::Failed)
            ->orWhere(fn ($blocked) => $blocked
                ->where('status', ItemStatus::Blocked)
                ->whereHas('openBlockers', fn ($blockers) => $blockers->where('type', BlockerType::EconomicRejected))));
    }
}
