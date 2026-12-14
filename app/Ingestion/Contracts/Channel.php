<?php

declare(strict_types=1);

namespace App\Ingestion\Contracts;

use App\Ingestion\Data\RunData;
use App\Models\ImportBatch;
use App\Models\Source;
use App\Models\User;

/**
 * How records arrive (MCP push now; API pull, file upload and webhooks later). A channel
 * acquires the import batch the raw records are stored in, before anything else happens.
 */
interface Channel
{
    /**
     * The batch for this run, created on its first part and locked for the caller's
     * transaction. It may already be finished: the caller decides what that means.
     */
    public function acquire(Source $source, User $actor, RunData $run): ImportBatch;
}
