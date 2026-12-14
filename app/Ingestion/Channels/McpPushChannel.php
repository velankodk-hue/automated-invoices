<?php

declare(strict_types=1);

namespace App\Ingestion\Channels;

use App\Enums\ImportBatchStatus;
use App\Enums\SourceChannel;
use App\Ingestion\Contracts\Channel;
use App\Ingestion\Data\RunData;
use App\Ingestion\Exceptions\IngestException;
use App\Models\ImportBatch;
use App\Models\Source;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * An MCP client (the scheduled Claude task) sends a run in parts; all parts of a run_id
 * share one import batch, unique per (source, client_run_id).
 */
final class McpPushChannel implements Channel
{
    public function acquire(Source $source, User $actor, RunData $run): ImportBatch
    {
        $batch = $this->lock($source, $run->runId);

        if (! $batch instanceof ImportBatch) {
            try {
                DB::transaction(fn (): ImportBatch => ImportBatch::query()->create([
                    'source_id' => $source->id,
                    'channel' => SourceChannel::McpPush,
                    'client_run_id' => $run->runId,
                    'status' => ImportBatchStatus::Processing,
                    'window_start' => $run->windowStart,
                    'window_end' => $run->windowEnd,
                    'batch_count' => $run->batchCount,
                    'declared_row_count' => $run->declaredRowCount,
                    'declared_total_minor' => $run->declaredTotal === null ? null : Money::toMinor($run->declaredTotal, $source->default_currency),
                    'created_by' => $actor->id,
                    'started_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException) {
                // A parallel part created it first; use that one.
            }

            $batch = $this->lock($source, $run->runId) ?? throw IngestException::unknownRun($run->runId);
        }

        // Every part repeats the run's declared values; a part that disagrees is a caller bug.
        $declaredTotalMinor = $run->declaredTotal === null ? null : Money::toMinor($run->declaredTotal, $source->default_currency);
        $mismatches = array_filter([
            'batch_count' => $batch->batch_count !== $run->batchCount,
            'declared_row_count' => $batch->declared_row_count !== $run->declaredRowCount,
            'declared_total' => $batch->declared_total_minor !== $declaredTotalMinor,
            'window_start' => $batch->window_start?->toDateString() !== $run->windowStart?->toDateString(),
            'window_end' => $batch->window_end?->toDateString() !== $run->windowEnd?->toDateString(),
        ]);

        if ($mismatches !== []) {
            throw IngestException::runMismatch($run->runId, implode(', ', array_keys($mismatches)));
        }

        return $batch;
    }

    private function lock(Source $source, string $runId): ?ImportBatch
    {
        return ImportBatch::query()
            ->where('source_id', $source->id)
            ->where('client_run_id', $runId)
            ->lockForUpdate()
            ->first();
    }
}
