<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ingest\RehashBillableItems;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * After a change to CanonicalItemHash, a transformer or a source's currency: recomputes the
 * items' data hashes, so the next run doesn't mark every item updated. Pause Horizon first.
 */
#[Description('Recompute the data hashes of all billable items')]
#[Signature('ingest:rehash')]
final class IngestRehashCommand extends Command
{
    public function handle(RehashBillableItems $rehash): int
    {
        $counts = $rehash->handle();

        $this->components->info(sprintf('Rehashed %d items.', $counts['rehashed']));

        if ($counts['untransformable'] > 0) {
            $this->components->warn(sprintf('%d items no longer transform: the next record for each is treated as a change.', $counts['untransformable']));
        }

        return self::SUCCESS;
    }
}
