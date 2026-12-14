<?php

declare(strict_types=1);

namespace App\Services\Geo\Data;

use App\Enums\TripScope;

/**
 * What a resolve run did: every item it resolved, and how many it skipped because a draft
 * fixes their scope.
 */
final readonly class ResolveSummary
{
    /**
     * @param  list<ResolvedItem>  $items
     */
    public function __construct(
        public array $items,
        public int $skipped,
    ) {}

    public function count(TripScope $scope): int
    {
        return count(array_filter($this->items, static fn (ResolvedItem $item): bool => $item->scope === $scope));
    }

    public function changed(): int
    {
        return count(array_filter($this->items, static fn (ResolvedItem $item): bool => $item->changed));
    }

    public function merge(self $other): self
    {
        return new self([...$this->items, ...$other->items], $this->skipped + $other->skipped);
    }
}
