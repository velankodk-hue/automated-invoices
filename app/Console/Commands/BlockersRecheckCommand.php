<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Blockers\BlockerEngine;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks the open hires for blockers now, as the nightly job does, and reports per hire. Like
 * every automatic check it never moves a failed hire back to queued.
 */
#[Description('Check open hires for blockers and report them')]
#[Signature('blockers:recheck {--item= : One hire by external ref, e.g. H1699}')]
final class BlockersRecheckCommand extends Command
{
    public function handle(BlockerEngine $engine): int
    {
        $query = BillableItem::query()->whereIn('status', BlockerEngine::OPEN_STATUSES)->orderBy('id');
        $ref = $this->option('item');

        if (is_string($ref) && $ref !== '') {
            $query->where('external_ref', strtoupper($ref));
        }

        $ids = $query->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        if ($ids === []) {
            $this->components->info('No open hires to check.');

            return self::SUCCESS;
        }

        $summary = $engine->evaluate($ids);

        $rows = BillableItem::query()
            ->with(['openBlockers' => fn ($blockers) => $blockers->select(['id', 'billable_item_id', 'type'])])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'external_ref', 'status', 'trip_scope', 'open_blocker_count'])
            ->map(static fn (BillableItem $item): array => [
                $item->external_ref,
                $item->status->value,
                $item->trip_scope->value,
                $item->open_blocker_count,
                $item->openBlockers->map(static fn (ItemBlocker $blocker): string => $blocker->type->value)->unique()->implode(', '),
            ])
            ->all();

        $this->table(['Hire', 'Status', 'Scope', 'Open', 'Blockers'], $rows);
        $this->components->info(sprintf('Checked %d, blocked %d, queued %d, skipped %d (route not resolved yet).', $summary->checked, $summary->blocked, $summary->queued, $summary->skipped));

        return self::SUCCESS;
    }
}
