<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use App\Enums\ImportBatchStatus;
use App\Models\ImportBatch;
use App\Support\Money;

/**
 * finish_run's answer: the batch's counts, the checksum against what the caller declared,
 * and every rejected record with its reason.
 */
final readonly class BatchSummary
{
    /** finish_run's status while records are still being transformed. */
    public const string PROCESSING = 'processing';

    /**
     * @param  list<array{external_ref: string|null, reason_code: string|null, errors: list<array{field: string, message: string}>}>  $rejected
     */
    public function __construct(
        public ImportBatch $batch,
        public string $status,
        public int $pending,
        public int $receivedRowCount,
        public int $receivedTotalMinor,
        public bool $checksumMatch,
        public int $missingBatches,
        public array $rejected,
        public string $currency,
    ) {}

    public function isFinished(): bool
    {
        return $this->status !== self::PROCESSING;
    }

    public function hasErrors(): bool
    {
        return $this->status === ImportBatchStatus::CompletedWithErrors->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $batch = $this->batch;

        return [
            'run_id' => $batch->client_run_id,
            'status' => $this->status,
            'pending' => $this->pending,
            'totals' => [
                'received' => $batch->received_count,
                'accepted' => $batch->accepted_count,
                'duplicate' => $batch->duplicate_count,
                'updated' => $batch->updated_count,
                'changed_after_draft' => $batch->changed_after_draft_count,
                'deferred' => $batch->deferred_count,
                'rejected' => $batch->rejected_count,
            ],
            'declared' => [
                'row_count' => $batch->declared_row_count,
                'total' => $batch->declared_total_minor === null ? null : $this->decimal($batch->declared_total_minor),
            ],
            'received' => [
                'row_count' => $this->receivedRowCount,
                'total' => $this->decimal($this->receivedTotalMinor),
            ],
            'checksum_match' => $this->checksumMatch,
            'batches' => ['declared' => $batch->batch_count, 'received' => $batch->batches_received, 'missing' => $this->missingBatches],
            'rejected' => $this->rejected,
        ];
    }

    private function decimal(int $minor): string
    {
        return (string) Money::fromMinor($minor, $this->currency)->getAmount();
    }
}
