<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Customers\FindCustomerCandidates;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Support\Monitoring\Scrubber;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The customer lookup for one unlinked client (spec §1.6): after each import batch, on "Search
 * again", and for every unlinked client in go-live matching. Unique per client until it starts;
 * a failure is retried and logged, and never touches the import.
 */
#[Tries(3)]
#[UniqueFor(600)]
final class FindCustomerCandidatesJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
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

    public function handle(FindCustomerCandidates $findCandidates): void
    {
        $client = SourceClient::query()->find($this->sourceClientId);

        if ($client instanceof SourceClient && EconomicAgreement::current()?->isConnected() === true) {
            $findCandidates->handle($client);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Customer lookup failed.', ['source_client_id' => $this->sourceClientId, 'error' => $exception instanceof Throwable ? Scrubber::throwableMessage($exception) : null]);
        // Counts as done for go-live's progress; "Search again" tries once more.
        SourceClient::query()->whereKey($this->sourceClientId)->update(['candidates_checked_at' => now()]);
    }
}
