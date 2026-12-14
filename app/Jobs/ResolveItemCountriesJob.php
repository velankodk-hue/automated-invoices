<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Geo\ResolveItemCountries;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Resolves one item's countries and trip scope after it arrived or changed. Unique until it
 * starts: a change that arrives while it runs queues another run, so the latest locations are
 * always resolved.
 */
#[Tries(3)]
#[UniqueFor(600)]
final class ResolveItemCountriesJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $itemId)
    {
        $this->onQueue('default');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function uniqueId(): string
    {
        return (string) $this->itemId;
    }

    public function handle(ResolveItemCountries $resolveItemCountries): void
    {
        $resolveItemCountries->handle([$this->itemId]);
    }
}
