<?php

declare(strict_types=1);

namespace App\Actions\Duplicates;

use App\Enums\EconomicInvoiceKind;
use App\Models\EconomicAgreement;
use App\Models\EconomicInvoiceText;
use App\Services\Economic\Data\InvoiceTextData;
use App\Services\Economic\Resources\InvoicesApi;
use App\Services\Invoicing\EconomicInvoiceIndex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * One step of an index run: the first step lists what to fetch (booked invoices not indexed
 * yet, every draft), each step then fetches up to STEP invoices with their lines. Steps keep a
 * queued job short; the state (fetched / total) is what the Imports screen shows.
 */
final readonly class IndexEconomicInvoices
{
    /** Small enough to finish well inside the job's 50 s timeout, with retries and the rate limit. */
    public const int STEP = 20;

    public function __construct(
        private InvoicesApi $invoices,
        private EconomicInvoiceIndex $index,
    ) {}

    /**
     * @return bool true when the run is finished (or there is nothing to index)
     */
    public function handle(EconomicAgreement $agreement): bool
    {
        $from = $this->index->windowStart();

        if (! $from instanceof CarbonImmutable) {
            return true;
        }

        $state = $this->index->state($agreement);

        if (! $state['running']) {
            $state = [...$state, 'running' => true, 'started_at' => CarbonImmutable::now()->toIso8601ZuluString('microsecond'), 'fetched' => 0, 'pending' => $this->plan($agreement, $from)];
            $state['total'] = count($state['pending']);
            $this->index->saveState($agreement, $state);
        }

        $batch = array_splice($state['pending'], 0, self::STEP);

        foreach ($batch as [$kindValue, $number]) {
            $kind = EconomicInvoiceKind::from($kindValue);
            $invoice = $this->invoices->find($kind, $number);

            if ($invoice instanceof InvoiceTextData) {
                $this->store($agreement, $invoice);
            } else {
                EconomicInvoiceText::query()->where(['economic_agreement_id' => $agreement->id, 'kind' => $kind, 'invoice_number' => $number])->delete();
            }

            $state['fetched']++;
        }

        if ($state['pending'] !== []) {
            $this->index->saveState($agreement, $state);

            return false;
        }

        $startedAt = CarbonImmutable::parse((string) $state['started_at']);
        $seconds = (int) $startedAt->diffInSeconds(CarbonImmutable::now(), true);
        $this->index->saveState($agreement, [
            ...$state,
            'running' => false,
            // The index shows e-conomic as it was when the run started.
            'finished_at' => $state['started_at'],
            'last_count' => $state['fetched'],
            'last_seconds' => $seconds,
        ]);

        Log::info('e-conomic invoice index updated.', ['agreement_id' => $agreement->id, 'invoices_fetched' => $state['fetched'], 'seconds' => $seconds]);

        return true;
    }

    /**
     * Booked invoices don't change, so only new numbers; drafts change, so all of them, and
     * drafts gone from e-conomic (booked or deleted) leave the index.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function plan(EconomicAgreement $agreement, CarbonImmutable $from): array
    {
        $booked = $this->numbers(EconomicInvoiceKind::Booked, $from);
        $known = EconomicInvoiceText::query()
            ->where('economic_agreement_id', $agreement->id)
            ->where('kind', EconomicInvoiceKind::Booked)
            ->pluck('invoice_number')
            ->map(intval(...))
            ->all();
        $drafts = $this->numbers(EconomicInvoiceKind::Draft, $from);

        EconomicInvoiceText::query()
            ->where('economic_agreement_id', $agreement->id)
            ->where('kind', EconomicInvoiceKind::Draft)
            ->whereNotIn('invoice_number', $drafts === [] ? [0] : $drafts)
            ->delete();

        return [
            ...array_map(static fn (int $number): array => [EconomicInvoiceKind::Booked->value, $number], array_values(array_diff($booked, $known))),
            ...array_map(static fn (int $number): array => [EconomicInvoiceKind::Draft->value, $number], $drafts),
        ];
    }

    /**
     * @return list<int>
     */
    private function numbers(EconomicInvoiceKind $kind, CarbonImmutable $from): array
    {
        $numbers = [];
        $skipPages = 0;

        do {
            $page = $this->invoices->page($kind, $skipPages++, $from);
            array_push($numbers, ...$page->numbers);
        } while ($page->hasNextPage);

        return array_values(array_unique($numbers));
    }

    private function store(EconomicAgreement $agreement, InvoiceTextData $invoice): void
    {
        EconomicInvoiceText::query()->updateOrCreate(
            ['economic_agreement_id' => $agreement->id, 'kind' => $invoice->kind, 'invoice_number' => $invoice->number],
            [
                'invoice_date' => $invoice->date,
                'customer_number' => $invoice->customerNumber,
                'customer_name' => $invoice->customerName === null ? null : mb_substr($invoice->customerName, 0, 255),
                'net_amount_minor' => $invoice->netAmountMinor,
                'currency' => $invoice->currency,
                'search_text' => $invoice->searchText,
                'indexed_at' => CarbonImmutable::now(),
            ],
        );
    }
}
