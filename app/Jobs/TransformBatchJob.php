<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Customers\QueueCustomerLinking;
use App\Ingestion\IngestPipeline;
use App\Models\ImportBatch;
use App\Models\SourceClient;
use Carbon\CarbonImmutable;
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
 * Tries: a deadlock or a lost connection leaves records pending for the retry. Each run
 * transforms at most CHUNK records and queues the next run for the rest, so it always ends
 * well inside its timeout (which must stay below the queue's retry_after).
 */
#[Timeout(60)]
#[Tries(3)]
#[UniqueFor(600)]
final class TransformBatchJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Records per run: a record takes milliseconds, so this ends far inside the timeout. */
    public const int CHUNK = 100;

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

    public function handle(IngestPipeline $pipeline, QueueCustomerLinking $queueCustomerLinking): void
    {
        $batch = ImportBatch::query()->find($this->importBatchId);

        if (! $batch instanceof ImportBatch) {
            return;
        }

        $startedAt = CarbonImmutable::now();
        $pipeline->transformPending($batch, self::CHUNK);

        if ($pipeline->hasPending($batch)) {
            // Unique only until it starts, so this queues the next run while this one ends.
            self::dispatch($batch->id);
        }

        // Once per batch, the clients it brought get their ad hoc link or customer lookup
        // (spec §1.6); those jobs run on the economic queue and never hold up the import.
        $queueCustomerLinking->handle(SourceClient::query()
            ->where('source_id', $batch->source_id)
            ->where('last_seen_at', '>=', $startedAt)
            ->lazyById());
    }
}
