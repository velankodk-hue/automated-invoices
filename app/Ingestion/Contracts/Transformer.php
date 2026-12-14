<?php

declare(strict_types=1);

namespace App\Ingestion\Contracts;

use App\Ingestion\Data\TransformResult;
use App\Models\RawRecord;

/**
 * Turns one raw record of a source into the canonical BillableItemData, or field errors.
 * Pure: reads only the record (and its source's settings), so it can be re-run any time.
 */
interface Transformer
{
    /** Stored on every raw record, so a fixed transformer can be re-run over old data. */
    public function version(): string;

    public function transform(RawRecord $record): TransformResult;
}
