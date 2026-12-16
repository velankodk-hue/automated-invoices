<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Customers\EnsureAdhocMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Links an ad hoc client to the settings' ad hoc customer (or removes that link when the flag
 * is switched off). Unique per client until it starts, so the latest flag and setting win.
 */
#[Tries(3)]
#[UniqueFor(600)]
final class EnsureAdhocMappingJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $sourceClientId)
    {
        $this->onQueue('economic');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function uniqueId(): string
    {
        return (string) $this->sourceClientId;
    }

    public function handle(EnsureAdhocMapping $ensureAdhocMapping): void
    {
        $client = SourceClient::query()->find($this->sourceClientId);

        if ($client instanceof SourceClient && EconomicAgreement::current()?->isConnected() === true) {
            $ensureAdhocMapping->handle($client);
        }
    }
}
