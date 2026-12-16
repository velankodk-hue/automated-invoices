<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\ImportBatchStatus;
use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Ingestion\Channels\McpPushChannel;
use App\Ingestion\Data\BatchSummary;
use App\Ingestion\Data\FieldError;
use App\Ingestion\Data\ReceivedRecord;
use App\Ingestion\Data\ReceiveResult;
use App\Ingestion\Data\RunData;
use App\Ingestion\Exceptions\IngestException;
use App\Ingestion\Support\JsonDecimal;
use App\Jobs\TransformBatchJob;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use App\Models\Source;
use App\Models\User;
use App\Support\Money;
use App\Support\PayloadHash;
use Brick\Math\Exception\MathException;
use Brick\Money\Exception\MoneyException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * Store raw → transform → validate → upsert → events (docs/ingestion-architecture.md §2).
 *
 * Stage 1 (receive) runs in the caller's request and only stores; stage 2
 * (transformPending, via TransformBatchJob) does the work per record; finish closes the
 * batch and checks it against what the caller declared.
 */
final readonly class IngestPipeline
{
    /** Parts of a record the raw envelope must have (raw.{client, hire, report_row}). */
    private const array RAW_PARTS = ['client', 'hire', 'report_row'];

    public function __construct(
        private McpPushChannel $channel,
        private RecordProcessor $processor,
    ) {}

    /**
     * Stage 1: stores every record of one part of a run as a pending raw record. A part
     * that was already stored is not stored again; the same answer is returned.
     *
     * @param  list<mixed>  $records  each {external_ref, raw: {client, hire, report_row}}
     *
     * @throws IngestException when the run can't take this part
     */
    public function receive(Source $source, User $actor, RunData $run, array $records, bool $dispatch = true): ReceiveResult
    {
        $result = DB::transaction(function () use ($source, $actor, $run, $records): ReceiveResult {
            $batch = $this->channel->acquire($source, $actor, $run);

            if ($run->batchIndex < 1 || $run->batchIndex > $batch->batch_count) {
                throw IngestException::runMismatch($run->runId, sprintf('batch_index %d is outside 1–%d', $run->batchIndex, $batch->batch_count));
            }

            $stored = RawRecord::query()
                ->where('import_batch_id', $batch->id)
                ->where('batch_index', $run->batchIndex)
                ->orderBy('id')
                ->get(['id', 'external_ref', 'status', 'reason_code', 'errors']);

            if ($stored->isNotEmpty()) {
                return new ReceiveResult($batch, $run->batchIndex, array_values($stored->map($this->receivedRecord(...))->all()), true);
            }

            if ($batch->finished_at !== null) {
                throw IngestException::runFinished($run->runId);
            }

            $received = [];
            $rejected = 0;

            foreach ($records as $record) {
                [$externalRef, $payload, $errors] = $this->inspect($record);

                $raw = RawRecord::query()->create([
                    'import_batch_id' => $batch->id,
                    'source_id' => $source->id,
                    'batch_index' => $run->batchIndex,
                    'external_ref' => $externalRef,
                    'payload' => $payload,
                    'payload_hash' => PayloadHash::of($payload),
                    'status' => $errors === [] ? RawRecordStatus::Pending : RawRecordStatus::Rejected,
                    'reason_code' => $errors === [] ? null : RawRecordReason::InvalidRecord,
                    'errors' => $errors === [] ? null : array_map(static fn (FieldError $error): array => $error->toArray(), $errors),
                    'received_at' => now(),
                ]);

                $rejected += $errors === [] ? 0 : 1;
                $received[] = $this->receivedRecord($raw);
            }

            ImportBatch::query()->whereKey($batch->id)->incrementEach([
                'received_count' => count($records),
                'rejected_count' => $rejected,
                'batches_received' => 1,
            ]);

            return new ReceiveResult($batch->refresh(), $run->batchIndex, $received, false);
        });

        if ($dispatch && $this->pendingCount($result->batch) > 0) {
            TransformBatchJob::dispatch($result->batch->id);
        }

        return $result;
    }

    /**
     * Stage 2: transforms the batch's pending records, one transaction each; at most $limit
     * of them when given, so a queued job stays inside its timeout.
     *
     * @return int the number of records processed
     */
    public function transformPending(ImportBatch $batch, ?int $limit = null): int
    {
        $ids = RawRecord::query()
            ->where('import_batch_id', $batch->id)
            ->where('status', RawRecordStatus::Pending)
            ->orderBy('id')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->pluck('id');

        $processed = 0;

        foreach ($ids as $id) {
            $processed += $this->processor->process((int) $id) instanceof RawRecordStatus ? 1 : 0;
        }

        return $processed;
    }

    /**
     * Waits up to $waitSeconds for the batch's records to be transformed, then closes it.
     * Still pending after that: answers "processing" and leaves the batch open, so the
     * caller can ask again. Asking again after it closed returns the same summary.
     *
     * @throws IngestException for an unknown run
     */
    /**
     * Closes a run that had nothing to send (batch_count 0): an empty batch is created for
     * its run_id and finished at once, so every run leaves a trace and sets last_import_at.
     * Repeating it returns the same summary.
     *
     * @throws IngestException for an inactive source, or a run_id that already has parts
     */
    public function finishEmpty(Source $source, User $actor, RunData $run): BatchSummary
    {
        $exists = ImportBatch::query()->where('source_id', $source->id)->where('client_run_id', $run->runId)->exists();

        if (! $exists && ! $source->is_active) {
            throw IngestException::sourceInactive($source->key);
        }

        // The channel refuses a run_id that was started with parts (batch_count differs).
        DB::transaction(fn (): ImportBatch => $this->channel->acquire($source, $actor, new RunData(
            runId: $run->runId,
            batchIndex: 0,
            batchCount: 0,
            windowStart: $run->windowStart,
            windowEnd: $run->windowEnd,
            declaredRowCount: 0,
            declaredTotal: '0.00',
        )));

        return $this->finish($source, $run->runId, 0);
    }

    public function hasPending(ImportBatch $batch): bool
    {
        return $this->pendingCount($batch) > 0;
    }

    public function finish(Source $source, string $runId, int $waitSeconds = 20): BatchSummary
    {
        $batch = ImportBatch::query()
            ->where('source_id', $source->id)
            ->where('client_run_id', $runId)
            ->first() ?? throw IngestException::unknownRun($runId);

        $deadline = now()->addSeconds($waitSeconds);

        while ($this->pendingCount($batch) > 0 && now()->lt($deadline)) {
            Sleep::for(500)->milliseconds();
        }

        $closed = $this->pendingCount($batch) > 0 ? null : DB::transaction(function () use ($batch, $source): ?ImportBatch {
            $locked = ImportBatch::query()->lockForUpdate()->findOrFail($batch->id);

            if ($locked->finished_at === null && $this->pendingCount($locked) > 0) {
                // A part committed between the check above and this lock: not done yet.
                return null;
            }

            if ($locked->finished_at === null) {
                $summary = $this->summary($locked, $source, BatchSummary::PROCESSING);
                $hasDataErrors = RawRecord::query()
                    ->where('import_batch_id', $locked->id)
                    ->where('status', RawRecordStatus::Rejected)
                    ->whereIn('reason_code', array_map(
                        static fn (RawRecordReason $reason): string => $reason->value,
                        array_filter(RawRecordReason::cases(), static fn (RawRecordReason $reason): bool => $reason->isDataError()),
                    ))
                    ->exists();

                $locked->fill([
                    'status' => $summary->checksumMatch && $summary->missingBatches === 0 && ! $hasDataErrors
                        ? ImportBatchStatus::Completed
                        : ImportBatchStatus::CompletedWithErrors,
                    'checksum_match' => $summary->checksumMatch,
                    'finished_at' => now(),
                ])->save();

                $source->forceFill(['last_import_at' => now()])->save();
            }

            return $locked;
        });

        if (! $closed instanceof ImportBatch) {
            // In case the job was lost; unique while queued, so this never doubles up.
            TransformBatchJob::dispatch($batch->id);

            return $this->summary($batch->refresh(), $source, BatchSummary::PROCESSING);
        }

        return $this->summary($closed, $source, $closed->status->value);
    }

    /**
     * The record's external ref (null when it has none usable), the payload to store and
     * what is wrong with its envelope. A malformed record is still stored, as sent.
     *
     * @return array{0: string|null, 1: array<array-key, mixed>, 2: list<FieldError>}
     */
    private function inspect(mixed $record): array
    {
        if (! is_array($record)) {
            return [null, ['record' => $record], [new FieldError('record', 'Each record must be an object.')]];
        }

        $errors = [];
        $ref = $record['external_ref'] ?? null;
        $externalRef = is_string($ref) && preg_match('/^[\x21-\x7E]{1,64}$/', trim($ref)) === 1 ? trim($ref) : null;

        if ($externalRef === null) {
            $errors[] = new FieldError('external_ref', 'external_ref must be the source\'s reference (1–64 plain characters).');
        }

        $raw = $record['raw'] ?? null;

        if (! is_array($raw)) {
            $errors[] = new FieldError('raw', 'raw must be an object with client, hire and report_row.');
        } else {
            foreach (self::RAW_PARTS as $part) {
                if (! is_array($raw[$part] ?? null) || $raw[$part] === []) {
                    $errors[] = new FieldError('raw.'.$part, sprintf('raw.%s must be a non-empty object.', $part));
                }
            }
        }

        return [$externalRef, is_array($raw) ? $raw : $record, $errors];
    }

    private function pendingCount(ImportBatch $batch): int
    {
        return RawRecord::query()
            ->where('import_batch_id', $batch->id)
            ->where('status', RawRecordStatus::Pending)
            ->count();
    }

    private function summary(ImportBatch $batch, Source $source, string $status): BatchSummary
    {
        $currency = $source->default_currency;
        $count = 0;
        $totalMinor = 0;
        $rejected = [];

        RawRecord::query()
            ->where('import_batch_id', $batch->id)
            ->select(['id', 'external_ref', 'payload', 'status', 'reason_code', 'errors'])
            ->lazyById(200)
            ->each(function (RawRecord $record) use (&$count, &$totalMinor, &$rejected, $currency): void {
                $count++;
                $totalMinor += $this->declaredAmount($record, $currency);

                if ($record->status === RawRecordStatus::Rejected) {
                    /** @var list<array{field: string, message: string}> $errors */
                    $errors = $record->errors ?? [];
                    $rejected[] = ['external_ref' => $record->external_ref, 'reason_code' => $record->reason_code?->value, 'errors' => $errors];
                }
            });

        $checksumMatch = ($batch->declared_row_count === null || $batch->declared_row_count === $count)
            && ($batch->declared_total_minor === null || $batch->declared_total_minor === $totalMinor);

        return new BatchSummary(
            batch: $batch,
            status: $status,
            pending: $this->pendingCount($batch),
            receivedRowCount: $count,
            receivedTotalMinor: $totalMinor,
            checksumMatch: $checksumMatch,
            missingBatches: max(0, $batch->batch_count - $batch->batches_received),
            rejected: $rejected,
            currency: $currency,
        );
    }

    /**
     * report_row.fullRevenueIncTax as the caller summed it for declared_total: null or
     * unreadable counts as 0.
     */
    private function declaredAmount(RawRecord $record, string $currency): int
    {
        $row = $record->payload['report_row'] ?? null;
        $decimal = is_array($row) ? JsonDecimal::toString($row['fullRevenueIncTax'] ?? null) : null;

        if ($decimal === null) {
            return 0;
        }

        try {
            return Money::toMinor($decimal, $currency);
        } catch (MathException|MoneyException) {
            return 0;
        }
    }

    private function receivedRecord(RawRecord $record): ReceivedRecord
    {
        if ($record->status === RawRecordStatus::Rejected && $record->reason_code === RawRecordReason::InvalidRecord) {
            /** @var list<array{field: string, message: string}> $errors */
            $errors = $record->errors ?? [];

            return new ReceivedRecord($record->external_ref, ReceivedRecord::REJECTED, $errors);
        }

        return new ReceivedRecord($record->external_ref, ReceivedRecord::RECEIVED);
    }
}
