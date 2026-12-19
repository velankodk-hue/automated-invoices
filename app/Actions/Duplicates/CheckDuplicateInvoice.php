<?php

declare(strict_types=1);

namespace App\Actions\Duplicates;

use App\Blockers\BlockerEngine;
use App\Blockers\RaisedBlockers;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Services\Invoicing\EconomicInvoiceIndex;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Rule 12: looks for the hire's ref and booking ref on an e-conomic invoice made outside the
 * app (spec §1.6). A match raises possible_duplicate_invoice; no match clears the blocker this
 * check raised before. Either way the hire is marked checked and the engine runs, which
 * releases a hire that was waiting for its check.
 */
final readonly class CheckDuplicateInvoice
{
    /** Blocker messages, stored as keys and translated when shown. */
    public const array MESSAGES = [
        'draft' => 'Hire :ref may already be invoiced: e-conomic draft :number (:date).',
        'booked' => 'Hire :ref may already be invoiced: e-conomic booked invoice :number (:date).',
    ];

    /** Matches kept in the blocker's context. */
    public const int MAX_MATCHES = 5;

    public function __construct(
        private EconomicInvoiceIndex $index,
        private RaisedBlockers $raisedBlockers,
        private BlockerEngine $engine,
    ) {}

    /**
     * @return bool false when the index isn't fresh: the caller waits for it and tries again
     */
    public function handle(BillableItem $item, EconomicAgreement $agreement): bool
    {
        if (! $this->index->isFresh($agreement)) {
            return false;
        }

        $matches = $this->index->search($agreement, array_values(array_filter([$item->source->invoiceReference($item->external_ref), $item->booking_ref])));

        if ($matches === []) {
            $this->raisedBlockers->clear([$item->id], BlockerType::PossibleDuplicateInvoice, BlockerResolution::AutoCleared);
        } else {
            $first = $matches[0]['invoice'];
            $this->raisedBlockers->raise(
                $item,
                BlockerType::PossibleDuplicateInvoice,
                'item.external_ref',
                self::MESSAGES[$first->kind->value],
                ['ref' => $matches[0]['ref'], 'number' => $first->invoice_number, 'date' => $first->invoice_date->toDateString()],
                ['matches' => array_map(static fn (array $match): array => [
                    'kind' => $match['invoice']->kind->value,
                    'number' => $match['invoice']->invoice_number,
                    'date' => $match['invoice']->invoice_date->toDateString(),
                    'customer_number' => $match['invoice']->customer_number,
                    'customer_name' => $match['invoice']->customer_name,
                    'amount' => (string) Money::fromMinor($match['invoice']->net_amount_minor, $match['invoice']->currency)->getAmount(),
                    'currency' => $match['invoice']->currency,
                    'matched_ref' => $match['ref'],
                ], array_slice($matches, 0, self::MAX_MATCHES))],
            );
        }

        BillableItem::query()->whereKey($item->id)->update(['duplicate_checked_at' => CarbonImmutable::now()]);
        $this->engine->evaluate([$item->id]);

        return true;
    }
}
