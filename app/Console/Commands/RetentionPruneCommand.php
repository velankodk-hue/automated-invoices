<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Retention\PruneExpiredRecords;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily: deletes API logs, failed jobs and notifications older than their retention setting.
 */
#[Signature('retention:prune {--dry-run : Only count what would be deleted}')]
#[Description('Delete operational data older than its retention setting')]
final class RetentionPruneCommand extends Command
{
    public function handle(PruneExpiredRecords $prune): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = $prune->handle($dryRun);

        $this->table(
            ['Table', $dryRun ? 'Would delete' : 'Deleted'],
            array_map(static fn (string $table, ?int $count): array => [$table, $count ?? 'off'], array_keys($counts), $counts),
        );

        return self::SUCCESS;
    }
}
