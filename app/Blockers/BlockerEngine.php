<?php

declare(strict_types=1);

namespace App\Blockers;

use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Blockers\Data\EvaluationSummary;
use App\Enums\BlockerKind;
use App\Enums\BlockerResolution;
use App\Enums\ItemStatus;
use App\Events\ItemBlocked;
use App\Events\ItemQueued;
use App\Events\ItemUnblocked;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Checks items against the rules (spec §1.3): one context per chunk, then one short locked
 * transaction per item that diffs the open computed blockers and sets the count and status.
 */
final readonly class BlockerEngine
{
    public const int CHUNK = 200;

    /** Statuses the engine checks; the others are left alone. */
    public const array OPEN_STATUSES = [ItemStatus::Received, ItemStatus::Blocked, ItemStatus::Failed, ItemStatus::Queued];

    public function __construct(private BlockerRegistry $registry) {}

    /**
     * @param  iterable<int>  $itemIds
     * @param  bool  $allowRequeue  a person's action on the item may move a failed item back to
     *                              queued; automatic checks never do (it stays failed until retried)
     */
    public function evaluate(iterable $itemIds, bool $allowRequeue = false): EvaluationSummary
    {
        $ids = array_values(array_unique(array_map(intval(...), [...$itemIds])));
        $summary = new EvaluationSummary;

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $items = BillableItem::query()
                ->with(['sourceClient', 'locations'])
                ->whereIn('id', $chunk)
                ->whereIn('status', self::OPEN_STATUSES)
                ->orderBy('id')
                ->get();

            $summary = $summary->merge(new EvaluationSummary(skipped: count($chunk) - $items->count()));
            $context = EvaluationContext::for($items);

            foreach ($items as $item) {
                $summary = $summary->merge($this->evaluateItem($item, $context, $allowRequeue));
            }
        }

        return $summary;
    }

    private function evaluateItem(BillableItem $item, EvaluationContext $context, bool $allowRequeue): EvaluationSummary
    {
        if ($item->trip_scope_resolved_at === null) {
            // Not resolved yet: resolving checks it when it finishes, so no early "country unresolved".
            return new EvaluationSummary(skipped: 1);
        }

        if ($item->duplicate_checked_at === null && $context->source($item)->coversDuplicateCheck($item)) {
            // Inside the duplicate-check window and not checked yet: the check runs the engine
            // when it finishes, so the hire is never queued before it. A hire queued before the
            // window covered it goes back to waiting.
            $this->holdForDuplicateCheck($item);

            return new EvaluationSummary(skipped: 1);
        }

        $violations = [];

        foreach ($this->registry->rules() as $rule) {
            if ($rule->appliesTo($item, $context)) {
                foreach ($rule->evaluate($item, $context) as $violation) {
                    $violations[$violation->key()] = $violation;
                }
            }
        }

        /** @var array{0: ItemStatus, 1: ItemStatus}|ItemStatus|null $outcome null: skipped; a status: unchanged */
        $outcome = DB::transaction(function () use ($item, $violations, $allowRequeue): array|ItemStatus|null {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->first();

            if ($locked === null || ! in_array($locked->status, self::OPEN_STATUSES, true)) {
                return null;
            }

            // The source changed the hire after the rules ran: its resolve checks it again.
            if ($locked->trip_scope_resolved_at === null || $locked->data_hash !== $item->data_hash) {
                return null;
            }

            $open = $this->syncBlockers($locked, $violations);
            $from = $locked->status;
            $to = match (true) {
                $open > 0 => ItemStatus::Blocked,
                ($from === ItemStatus::Failed || $locked->retry_required_at !== null) && ! $allowRequeue => ItemStatus::Failed,
                default => ItemStatus::Queued,
            };

            if ($locked->open_blocker_count !== $open) {
                $locked->forceFill(['open_blocker_count' => $open])->save();
            }

            if ($from !== $to) {
                $locked->transitionTo($to);
            }

            $item->setRawAttributes($locked->getAttributes(), true);

            return $from === $to ? $to : [$from, $to];
        }, 3);

        if ($outcome === null) {
            return new EvaluationSummary(skipped: 1);
        }

        if ($outcome instanceof ItemStatus) {
            return new EvaluationSummary(checked: 1, blocked: $outcome === ItemStatus::Blocked ? 1 : 0, queued: $outcome === ItemStatus::Queued ? 1 : 0);
        }

        $change = $outcome;
        [$from, $to] = $change;

        if ($to === ItemStatus::Blocked) {
            ItemBlocked::dispatch($item);
        } elseif ($from === ItemStatus::Blocked) {
            ItemUnblocked::dispatch($item);
        }

        if ($to === ItemStatus::Queued) {
            ItemQueued::dispatch($item);
        }

        return new EvaluationSummary(checked: 1, blocked: $to === ItemStatus::Blocked ? 1 : 0, queued: $to === ItemStatus::Queued ? 1 : 0);
    }

    private function holdForDuplicateCheck(BillableItem $item): void
    {
        if ($item->status !== ItemStatus::Queued) {
            return;
        }

        DB::transaction(function () use ($item): void {
            $locked = BillableItem::query()->whereKey($item->id)->lockForUpdate()->first();

            if ($locked?->status === ItemStatus::Queued && $locked->duplicate_checked_at === null) {
                $locked->transitionTo(ItemStatus::Received);
                $item->setRawAttributes($locked->getAttributes(), true);
            }
        }, 3);
    }

    /**
     * Inserts new computed blockers, refreshes kept ones, auto-clears gone ones; raised blockers
     * are left alone but count. Returns the number of open blockers.
     *
     * @param  array<string, BlockerViolation>  $violations  by type:field
     */
    private function syncBlockers(BillableItem $item, array $violations): int
    {
        $now = CarbonImmutable::now();
        $open = ItemBlocker::query()->where('billable_item_id', $item->id)->whereNull('resolved_at')->lockForUpdate()->get();
        $raised = 0;
        $kept = [];

        foreach ($open as $blocker) {
            if ($blocker->kind === BlockerKind::Raised) {
                $raised++;

                continue;
            }

            $key = $blocker->type->value.':'.($blocker->field ?? '');
            $violation = $violations[$key] ?? null;

            if ($violation === null) {
                $blocker->forceFill(['resolved_at' => $now, 'resolution' => BlockerResolution::AutoCleared])->save();

                continue;
            }

            $kept[$key] = true;
            $blocker->fill([
                'message_key' => $violation->messageKey,
                'message_params' => $violation->params === [] ? null : $violation->params,
                'context' => $violation->context === [] ? null : $violation->context,
            ]);

            if ($blocker->isDirty()) {
                $blocker->save();
            }
        }

        foreach ($violations as $key => $violation) {
            if (isset($kept[$key])) {
                continue;
            }

            ItemBlocker::query()->create([
                'billable_item_id' => $item->id,
                'type' => $violation->type,
                'kind' => BlockerKind::Computed,
                'field' => $violation->field,
                'message_key' => $violation->messageKey,
                'message_params' => $violation->params === [] ? null : $violation->params,
                'context' => $violation->context === [] ? null : $violation->context,
                'detected_at' => $now,
            ]);
        }

        return count($violations) + $raised;
    }
}
