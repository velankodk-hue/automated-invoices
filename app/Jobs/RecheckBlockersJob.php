<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Blockers\BlockerEngine;
use App\Models\BillableItem;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Re-checks the blockers of the open hires in a scope: all, one source, one client, or a list
 * of hires. The engine works in chunks of 200. Unique per scope until it starts, so a burst of
 * triggers queues one run, and a trigger during a run queues the next.
 */
#[Tries(3)]
#[Timeout(900)]
// A lost job must not hold the lock forever and silence every later re-check of its scope.
#[UniqueFor(3600)]
final class RecheckBlockersJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>|null  $itemIds
     */
    private function __construct(
        public readonly ?int $sourceId = null,
        public readonly ?int $clientId = null,
        public readonly ?array $itemIds = null,
    ) {}

    public static function all(): self
    {
        return new self;
    }

    public static function forSource(int $sourceId): self
    {
        return new self(sourceId: $sourceId);
    }

    public static function forClient(int $clientId): self
    {
        return new self(clientId: $clientId);
    }

    /**
     * @param  iterable<int>  $itemIds
     */
    public static function forItems(iterable $itemIds): self
    {
        $ids = array_values(array_unique(array_map(intval(...), [...$itemIds])));
        sort($ids);

        return new self(itemIds: $ids);
    }

    public function uniqueId(): string
    {
        return match (true) {
            $this->itemIds !== null => 'items:'.hash('xxh128', implode(',', $this->itemIds)),
            $this->clientId !== null => 'client:'.$this->clientId,
            $this->sourceId !== null => 'source:'.$this->sourceId,
            default => 'all',
        };
    }

    public function handle(BlockerEngine $engine): void
    {
        $engine->evaluate($this->itemIds());
    }

    /**
     * @return list<int>
     */
    public function itemIds(): array
    {
        if ($this->itemIds !== null) {
            return $this->itemIds;
        }

        return array_values(array_map(intval(...), BillableItem::query()
            ->whereIn('status', BlockerEngine::OPEN_STATUSES)
            ->when($this->sourceId !== null, fn ($query) => $query->where('source_id', $this->sourceId))
            ->when($this->clientId !== null, fn ($query) => $query->where('source_client_id', $this->clientId))
            ->orderBy('id')
            ->pluck('id')
            ->all()));
    }
}
