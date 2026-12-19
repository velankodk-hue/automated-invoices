<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Ingestion\Data\BillableItemData;
use App\Ingestion\Exceptions\SourceConfigurationException;
use App\Ingestion\Support\CanonicalItemHash;
use App\Models\RawRecord;

/**
 * A stored raw record transformed in memory, without touching the hire: what a deferred or
 * changed-after-draft record would set, and its data hash.
 */
final readonly class RecordPreview
{
    public function __construct(private SourceRegistry $registry) {}

    public function data(RawRecord $record): ?BillableItemData
    {
        try {
            return $this->registry->transformerFor($record->source)->transform($record)->item;
        } catch (SourceConfigurationException) {
            return null;
        }
    }

    public function dataHash(RawRecord $record): ?string
    {
        $data = $this->data($record);

        return $data instanceof BillableItemData ? CanonicalItemHash::of($data) : null;
    }
}
