<?php

declare(strict_types=1);

namespace App\Ingestion\Exceptions;

use RuntimeException;

/**
 * A request the pipeline refuses as a whole (nothing stored); the message is safe to show
 * to the caller.
 */
final class IngestException extends RuntimeException
{
    public static function runFinished(string $runId): self
    {
        return new self(sprintf('Run %s is already finished; start a new run_id.', $runId));
    }

    public static function runMismatch(string $runId, string $detail): self
    {
        return new self(sprintf('Run %s was started with different values: %s.', $runId, $detail));
    }

    public static function unknownRun(string $runId): self
    {
        return new self(sprintf('No records were received for run %s. If the run had nothing to send, call finish_run with batch_count 0.', $runId));
    }

    public static function sourceInactive(string $key): self
    {
        return new self(sprintf('Source "%s" is not active; an administrator can activate it in Settings → Sources.', $key));
    }
}
