<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use App\Models\ImportBatch;

/**
 * Stage 1's answer for one part of a run.
 */
final readonly class ReceiveResult
{
    /**
     * @param  list<ReceivedRecord>  $records
     */
    public function __construct(
        public ImportBatch $batch,
        public int $batchIndex,
        public array $records,
        public bool $alreadyReceived,
    ) {}
}
