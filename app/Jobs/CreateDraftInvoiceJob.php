<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Invoicing\CreateDraftInvoice;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Exceptions\EconomicRateLimitedException;
use App\Services\Economic\Exceptions\EconomicUnavailableException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Throwable;

/**
 * Creates the draft invoice for one queued hire (CreateDraftInvoice). Unique per hire until it
 * finished, so it is never queued twice; the action also holds a per-hire lock in case two
 * workers get it anyway. Transient e-conomic errors (timeouts, 5xx, 429) are thrown, so the job
 * is tried again with backoff; each try checks e-conomic for the draft before posting. When the
 * tries are used up the hire is failed and waits for a person's Retry.
 *
 * The timeout stays below the economic queue's retry_after (tests/Arch/QueueTimeoutTest.php).
 */
#[Tries(4)]
#[Timeout(120)]
// Covers every try with its backoff, so a lost job can't silence the hire's next draft for long.
#[UniqueFor(1200)]
final class CreateDraftInvoiceJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $itemId, public readonly bool $manual = false)
    {
        $this->onQueue('economic');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    /**
     * A person's request is unique apart from the automatic job: an automatic job still waiting
     * (it skips while the switch is off) must not swallow "Create drafts now" or Retry. Two jobs
     * for one hire never both send: the cache lock and the claim let only one through.
     */
    public function uniqueId(): string
    {
        return $this->itemId.($this->manual ? ':manual' : '');
    }

    /**
     * @throws EconomicException transient errors, retried
     */
    public function handle(CreateDraftInvoice $createDraftInvoice): void
    {
        $createDraftInvoice->handle($this->itemId, $this->manual);
    }

    public function failed(?Throwable $exception): void
    {
        $messages = CreateDraftInvoice::MESSAGES;

        // Stored as a key: the worker's language isn't the reader's.
        [$key, $params] = match (true) {
            $exception instanceof EconomicRateLimitedException => [$messages['rate_limited'], []],
            $exception instanceof EconomicUnavailableException && $exception->status !== null => [$messages['unavailable_status'], ['status' => $exception->status]],
            $exception instanceof EconomicUnavailableException => [$messages['unreachable'], []],
            default => [$messages['stopped'], []],
        };

        app(CreateDraftInvoice::class)->markFailed($this->itemId, $key, $params, $exception?->getMessage());
    }
}
