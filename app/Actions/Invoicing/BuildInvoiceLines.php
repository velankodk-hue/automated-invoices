<?php

declare(strict_types=1);

namespace App\Actions\Invoicing;

use App\Enums\BlockerType;
use App\Enums\InvoiceLineKind;
use App\Enums\TripScope;
use App\Exceptions\InvoiceNotBuildable;
use App\Models\BillableItem;
use App\Models\MerchantChargeDecision;
use App\Services\Invoicing\Data\DraftLine;
use App\Services\Invoicing\Data\DraftLines;
use App\Settings\InvoicingSettings;
use App\Support\Format;
use App\Support\Money;
use App\Support\RouteSummary;

/**
 * The lines of a hire's draft invoice: the hire on product 1008 (domestic) or 1002
 * (international), plus a 1007 merchant charge of the decision's rate when the client pays by
 * payment link. Used by the sheet's Invoice preview now; phase 8 sends exactly these lines.
 *
 * Line texts are the invoice's own language (English), not the UI's.
 */
final readonly class BuildInvoiceLines
{
    public function __construct(private InvoicingSettings $settings) {}

    /**
     * @throws InvoiceNotBuildable while the product, amount or merchant charge is undecided
     */
    public function handle(BillableItem $item): DraftLines
    {
        $item->loadMissing(['sourceClient', 'locations']);
        $decision = $item->sourceClient->may_pay_by_link
            ? MerchantChargeDecision::query()->where('source_id', $item->source_id)->where('external_ref', $item->external_ref)->first()
            : null;

        $reasons = array_keys(array_filter([
            BlockerType::SettingsIncomplete->value => trim($this->settings->product_international) === '' || trim($this->settings->product_domestic) === '' || trim($this->settings->product_merchant_charge) === '',
            BlockerType::TripScopeUnresolved->value => $item->trip_scope === TripScope::Unresolved,
            BlockerType::MerchantChargeUnanswered->value => $item->sourceClient->may_pay_by_link && ! $decision instanceof MerchantChargeDecision,
            BlockerType::AmountInvalid->value => $item->amount_minor === null || $item->amount_minor <= 0,
        ]));

        if ($reasons !== [] || $item->amount_minor === null) {
            throw new InvoiceNotBuildable($item->external_ref, array_map(BlockerType::from(...), $reasons));
        }

        $lines = [new DraftLine(
            InvoiceLineKind::Item,
            $item->trip_scope === TripScope::Domestic ? $this->settings->product_domestic : $this->settings->product_international,
            $this->description($item),
            1,
            $item->amount_minor,
        )];

        if ($decision?->applies === true) {
            $lines[] = new DraftLine(
                InvoiceLineKind::MerchantCharge,
                $this->settings->product_merchant_charge,
                sprintf('Payment link charge %s%% · %s', Money::basisPointsToPercent($decision->rate_bps), $item->external_ref),
                1,
                Money::percentageOfMinor($item->amount_minor, $decision->rate_bps),
            );
        }

        return new DraftLines($lines, $item->currency);
    }

    /**
     * "01.12.2026 10:05 Hotel Kämp - Keilaranta 13, Espoo · Business Sedan · H1723". A plain
     * hyphen, as e-conomic's PDF font prints no arrow; the date is written like the heading's.
     */
    private function description(BillableItem $item): string
    {
        $pickup = $item->service_started_at->setTimezone($item->source_time_zone ?? Format::displayTimezone());

        return implode(' · ', array_filter([
            trim($pickup->format('d.m.Y H:i').' '.RouteSummary::short($item->locations->sortBy('sequence'), withStops: false, separator: ' - ')),
            $item->vehicle_type,
            $item->external_ref,
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
