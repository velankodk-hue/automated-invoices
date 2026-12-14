<?php

declare(strict_types=1);

namespace App\Ingestion\Contracts;

/**
 * API pull sources (not built yet): fetches pages of raw records from a cursor. The
 * cursor is saved only after the raw records are committed.
 */
interface SourceConnector
{
    /**
     * @return iterable<array<string, mixed>>
     */
    public function fetch(?string $cursor): iterable;

    public function nextCursor(): ?string;
}
