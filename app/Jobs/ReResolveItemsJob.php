<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Geo\ResolveItemCountries;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;

/**
 * Re-resolves the items an Addresses edit affects (a country chosen for an address, an alias
 * or a city changed): "fix once, unblock many". At most ResolveItemCountries::CHUNK items per job.
 */
#[Tries(3)]
final class ReResolveItemsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>  $itemIds
     */
    public function __construct(public readonly array $itemIds)
    {
        $this->onQueue('default');
    }

    /**
     * One job per chunk of items; nothing when the list is empty.
     *
     * @param  iterable<int>  $itemIds
     */
    public static function dispatchFor(iterable $itemIds): int
    {
        $ids = array_values(array_unique([...$itemIds]));

        // A caller may hold a transaction (SetLocationCountry): resolve what it committed.
        foreach (array_chunk($ids, ResolveItemCountries::CHUNK) as $chunk) {
            self::dispatch($chunk)->afterCommit();
        }

        return count($ids);
    }

    public function handle(ResolveItemCountries $resolveItemCountries): void
    {
        $resolveItemCountries->handle($this->itemIds);
    }
}
