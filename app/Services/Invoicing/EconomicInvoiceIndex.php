<?php

declare(strict_types=1);

namespace App\Services\Invoicing;

use App\Blockers\BlockerEngine;
use App\Enums\EconomicInvoiceKind;
use App\Enums\ItemStatus;
use App\Models\EconomicAgreement;
use App\Models\EconomicInvoiceText;
use App\Models\Invoice;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;

/**
 * The duplicate-check index of e-conomic invoices (economic_invoice_texts) and the state of
 * its runs. Hand-made invoices carry the hire ref in a line, which e-conomic can't filter on,
 * so the texts are kept here while any source is inside its duplicate-check window.
 */
final readonly class EconomicInvoiceIndex
{
    /** How old the last finished run may be for a check to trust the index. */
    public const int FRESH_MINUTES = 15;

    /** Booked invoices are indexed from this many days before the earliest cut-over. */
    public const int DAYS_BEFORE_CUT_OVER = 90;

    /** Without a cut-over, this many days back. */
    public const int DAYS_WITHOUT_CUT_OVER = 365;

    private const int ABANDONED_AFTER_MINUTES = 15;

    /** Refs found in another word (H1699 in H16990) are no match. */
    private const string REF_PATTERN = '/(?<![A-Z0-9])%s(?![A-Z0-9])/u';

    /**
     * The earliest invoice date to index; null when no source is inside its window any more
     * and no hire it covers still waits for its check.
     */
    public function windowStart(): ?CarbonImmutable
    {
        $today = CarbonImmutable::today()->toDateString();
        // A source still needs the index after its date while hires it covers wait for their
        // check (one driven on the last day and imported the day after, or checks that kept
        // failing): otherwise those hires would wait in received for ever.
        $sources = Source::query()
            ->whereNotNull('duplicate_check_until')
            ->where(static fn (Builder $query) => $query
                ->whereDate('duplicate_check_until', '>=', $today)
                ->orWhereExists(static fn (QueryBuilder $pending) => $pending
                    ->selectRaw('1')
                    ->from('billable_items')
                    ->whereColumn('billable_items.source_id', 'sources.id')
                    ->whereIn('billable_items.status', array_map(static fn (ItemStatus $status): string => $status->value, BlockerEngine::OPEN_STATUSES))
                    ->whereNull('billable_items.duplicate_checked_at')
                    // Two days of margin for the source's time zone; coversDuplicateCheck decides per hire.
                    ->whereRaw('billable_items.service_started_at < DATE_ADD(sources.duplicate_check_until, INTERVAL 2 DAY)')))
            ->get(['id', 'cut_over_date', 'duplicate_check_until']);

        if ($sources->isEmpty()) {
            return null;
        }

        $cutOvers = $sources->map(static fn (Source $source): ?CarbonImmutable => $source->cut_over_date);

        return $cutOvers->contains(null)
            ? CarbonImmutable::today()->subDays(self::DAYS_WITHOUT_CUT_OVER)
            : $cutOvers->filter()->min()?->subDays(self::DAYS_BEFORE_CUT_OVER);
    }

    /**
     * @return array{running: bool, started_at: string|null, finished_at: string|null, total: int, fetched: int, pending: list<array{0: string, 1: int}>, last_count: int|null, last_seconds: int|null}
     */
    public function state(EconomicAgreement $agreement): array
    {
        $state = Cache::get($this->key($agreement));
        $state = is_array($state) ? $state : [];

        /** @var list<array{0: string, 1: int}> $pending */
        $pending = is_array($state['pending'] ?? null) ? array_values($state['pending']) : [];

        return [
            // A run whose steps stopped (worker gone) counts as stopped: the next run plans again.
            'running' => ($state['running'] ?? false) === true && is_int($state['saved_at'] ?? null) && $state['saved_at'] >= CarbonImmutable::now()->subMinutes(self::ABANDONED_AFTER_MINUTES)->getTimestamp(),
            'started_at' => is_string($state['started_at'] ?? null) ? $state['started_at'] : null,
            'finished_at' => is_string($state['finished_at'] ?? null) ? $state['finished_at'] : null,
            'total' => is_int($state['total'] ?? null) ? $state['total'] : 0,
            'fetched' => is_int($state['fetched'] ?? null) ? $state['fetched'] : 0,
            'pending' => $pending,
            'last_count' => is_int($state['last_count'] ?? null) ? $state['last_count'] : null,
            'last_seconds' => is_int($state['last_seconds'] ?? null) ? $state['last_seconds'] : null,
        ];
    }

    /**
     * @param  array{running: bool, started_at: string|null, finished_at: string|null, total: int, fetched: int, pending: list<array{0: string, 1: int}>, last_count: int|null, last_seconds: int|null}  $state
     */
    public function saveState(EconomicAgreement $agreement, array $state): void
    {
        Cache::forever($this->key($agreement), [...$state, 'saved_at' => CarbonImmutable::now()->getTimestamp()]);
    }

    public function isFresh(EconomicAgreement $agreement): bool
    {
        $finishedAt = $this->state($agreement)['finished_at'];

        return $finishedAt !== null && CarbonImmutable::parse($finishedAt)->gt(CarbonImmutable::now()->subMinutes(self::FRESH_MINUTES));
    }

    /**
     * Indexed invoices that mention any of the refs as a whole word, except invoices the app
     * made itself (their numbers are in our invoices table).
     *
     * @param  list<string>  $refs
     * @return list<array{invoice: EconomicInvoiceText, ref: string}>
     */
    public function search(EconomicAgreement $agreement, array $refs): array
    {
        $refs = array_values(array_unique(array_filter(array_map(static fn (string $ref): string => mb_strtoupper(trim($ref)), $refs), static fn (string $ref): bool => $ref !== '')));

        if ($refs === []) {
            return [];
        }

        $ownInvoices = Invoice::query()
            ->where('economic_agreement_id', $agreement->id)
            ->get(['economic_draft_number', 'economic_booked_number']);
        $ownDrafts = $ownInvoices->pluck('economic_draft_number')->filter()->all();
        $ownBooked = $ownInvoices->pluck('economic_booked_number')->filter()->all();

        $candidates = EconomicInvoiceText::query()
            ->where('economic_agreement_id', $agreement->id)
            ->where(static function ($query) use ($refs): void {
                foreach ($refs as $ref) {
                    $query->orWhere('search_text', 'like', '%'.addcslashes($ref, '%_\\').'%');
                }
            })
            ->orderByDesc('invoice_date')
            ->orderBy('id')
            ->get();

        $matches = [];

        foreach ($candidates as $invoice) {
            $own = $invoice->kind === EconomicInvoiceKind::Draft ? $ownDrafts : $ownBooked;

            if (in_array($invoice->invoice_number, $own, true)) {
                continue;
            }

            foreach ($refs as $ref) {
                if (preg_match(sprintf(self::REF_PATTERN, preg_quote($ref, '/')), $invoice->search_text) === 1) {
                    $matches[] = ['invoice' => $invoice, 'ref' => $ref];

                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * Deletes the index once no source needs it any more, and booked invoices older than the
     * window. Returns the number of rows deleted.
     */
    public function prune(): int
    {
        $start = $this->windowStart();

        if (! $start instanceof CarbonImmutable) {
            EconomicAgreement::query()->pluck('id')->each(fn (int $id): bool => Cache::forget($this->keyFor($id)));

            return EconomicInvoiceText::query()->delete();
        }

        return EconomicInvoiceText::query()->whereDate('invoice_date', '<', $start->toDateString())->delete();
    }

    private function key(EconomicAgreement $agreement): string
    {
        return $this->keyFor($agreement->id);
    }

    private function keyFor(int $agreementId): string
    {
        return 'economic-invoice-index:'.$agreementId;
    }
}
