<?php

declare(strict_types=1);

use App\Actions\Invoicing\BuildInvoiceLines;
use App\Enums\BlockerType;
use App\Enums\InvoiceLineKind;
use App\Enums\TripScope;
use App\Exceptions\InvoiceNotBuildable;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Models\MerchantChargeDecision;

function linesFor(BillableItem $item): App\Services\Invoicing\Data\DraftLines
{
    return app(BuildInvoiceLines::class)->handle($item->refresh());
}

it('puts a domestic hire on 1008 and an international one on 1002', function (TripScope $scope, string $product): void {
    $lines = linesFor(readyHire(['trip_scope' => $scope, 'amount_minor' => 8_500]));

    expect($lines->lines)->toHaveCount(1)
        ->and($lines->lines[0]->kind)->toBe(InvoiceLineKind::Item)
        ->and($lines->lines[0]->productNumber)->toBe($product)
        ->and($lines->totalMinor())->toBe(8_500);
})->with([[TripScope::Domestic, '1008'], [TripScope::International, '1002']]);

it('adds the merchant charge at the decision\'s rate, rounded half-up to the cent', function (int $amount, int $charge): void {
    $item = readyHire(['amount_minor' => $amount], ['may_pay_by_link' => true]);
    MerchantChargeDecision::factory()->create(['source_id' => $item->source_id, 'external_ref' => $item->external_ref, 'rate_bps' => 400]);

    $lines = linesFor($item);

    expect($lines->lines[1]->kind)->toBe(InvoiceLineKind::MerchantCharge)
        ->and($lines->lines[1]->productNumber)->toBe('1007')
        ->and($lines->lines[1]->unitNetPriceMinor)->toBe($charge)
        ->and($lines->totalMinor())->toBe($amount + $charge);
})->with([
    '100.00 → 4.00, total 104.00' => [10_000, 400],
    '437.30 → 17.49' => [43_730, 1_749],
]);

it('adds no merchant charge when the answer is No or the client cannot pay by link', function (bool $mayPayByLink, bool $applies): void {
    $item = readyHire(['amount_minor' => 10_000], ['may_pay_by_link' => $mayPayByLink]);
    MerchantChargeDecision::factory()->create(['source_id' => $item->source_id, 'external_ref' => $item->external_ref, 'applies' => $applies]);

    expect(linesFor($item)->lines)->toHaveCount(1)
        ->and(linesFor($item)->totalMinor())->toBe(10_000);
})->with(['answered No' => [true, false], 'client not by link' => [false, true]]);

it('writes the hire line as the reference design: local time, short route, vehicle, ref', function (): void {
    $item = readyHire(['service_started_at' => '2026-12-01 08:05:00', 'source_time_zone' => 'Europe/Helsinki', 'vehicle_type' => 'Business Sedan', 'external_ref' => 'H1723']);
    ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 0, 'address' => 'Hotel Kämp, Pohjoisesplanadi 29, 00100 Helsinki, Finland']);
    ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 1, 'address' => 'Keilaranta 13, 02150 Espoo, Finland']);

    expect(linesFor($item)->lines[0]->description)->toBe('01.12.2026 10:05 Hotel Kämp - Keilaranta 13, Espoo · Business Sedan · H1723');
});

it('refuses to build lines while the product, amount or merchant charge is undecided', function (): void {
    $item = readyHire(['trip_scope' => TripScope::Unresolved, 'amount_minor' => null], ['may_pay_by_link' => true]);

    try {
        linesFor($item);
        $this->fail('Expected InvoiceNotBuildable.');
    } catch (InvoiceNotBuildable $exception) {
        expect($exception->reasons)->toEqualCanonicalizing([BlockerType::TripScopeUnresolved, BlockerType::MerchantChargeUnanswered, BlockerType::AmountInvalid]);
    }
});
