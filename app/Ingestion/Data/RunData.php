<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use Carbon\CarbonImmutable;

/**
 * One part of an import run as the caller declared it (the "run" object of submit_records).
 */
final readonly class RunData
{
    public function __construct(
        public string $runId,
        public int $batchIndex,
        public int $batchCount,
        public ?CarbonImmutable $windowStart = null,
        public ?CarbonImmutable $windowEnd = null,
        public ?int $declaredRowCount = null,
        public ?string $declaredTotal = null,
    ) {}
}
