<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Customers\LinkExactMatch;
use App\Models\SourceClient;
use App\Models\User;
use App\Support\Monitoring\Scrubber;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One client of "Link all exact matches", on the economic queue. A candidate that is no
 * longer an exact match is left for a person.
 */
#[Tries(3)]
#[UniqueFor(600)]
final class LinkExactMatchJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $sourceClientId, public readonly int $userId)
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

    public function handle(LinkExactMatch $linkExactMatch): void
    {
        $client = SourceClient::query()->find($this->sourceClientId);
        $user = User::query()->find($this->userId);

        if (! $client instanceof SourceClient || ! $user instanceof User) {
            return;
        }

        try {
            if (! $linkExactMatch->handle($user, $client) instanceof \App\Models\CustomerMapping) {
                Log::info('Exact match no longer exact; left for a person.', ['source_client_id' => $client->id]);
            }
        } catch (ValidationException $exception) {
            // Missing or barred meanwhile, or no agreement: left for a person.
            Log::info('Exact match not linked.', ['source_client_id' => $client->id, 'error' => Scrubber::throwableMessage($exception)]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('Linking an exact match failed.', ['source_client_id' => $this->sourceClientId, 'error' => $exception instanceof Throwable ? Scrubber::throwableMessage($exception) : null]);
    }
}
