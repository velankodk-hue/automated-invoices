<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Ingestion\IngestPipeline;
use App\Models\ImportBatch;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Stage 2 of the ingest: transforms every pending raw record of a batch. Unique until it
 * starts, so parts arriving quickly queue one job; a part that arrives while it runs gets
 * its own job, and each record is locked, so two jobs never process the same record.
 *
 * The unique lock expires, so a lost job never blocks the re-dispatch from finish_run.
 * Tries: a deadlock or a lost connection leaves records pending for the retry.
 */
#[Timeout(300)]
#[Tries(3)]
#[UniqueFor(600)]
final class TransformBatchJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $importBatchId)
    {
        $this->onQueue('default');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30];
    }

    public function uniqueId(): string
    {
        return (string) $this->importBatchId;
    }

    public function handle(IngestPipeline $pipeline): void
    {
        $batch = ImportBatch::query()->find($this->importBatchId);

        if ($batch instanceof ImportBatch) {
            $pipeline->transformPending($batch);
        }
    }
}
