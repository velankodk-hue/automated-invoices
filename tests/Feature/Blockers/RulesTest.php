<?php

declare(strict_types=1);

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Blockers\Rules\AdhocRecipientMissing;
use App\Blockers\Rules\AmountInvalid;
use App\Blockers\Rules\BeforeCutOver;
use App\Blockers\Rules\CurrencyNotEnabled;
use App\Blockers\Rules\CustomerNotLinked;
use App\Blockers\Rules\EconomicConnectionFailed;
use App\Blockers\Rules\MerchantChargeUnanswered;
use App\Blockers\Rules\SettingsIncomplete;
use App\Blockers\Rules\StatusNotImportable;
use App\Blockers\Rules\TripScopeUnresolved;
use App\Enums\AgreementStatus;
use App\Enums\TripScope;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\ItemLocation;
use App\Models\MerchantChargeDecision;
use App\Models\Source;
use App\Settings\InvoicingSettings;
use Illuminate\Support\Facades\Log;

/**
 * Runs one rule on one hire with a freshly built context, as the engine does.
 *
 * @param  class-string<BlockerRule>  $rule
 * @return list<BlockerViolation>|null null when the rule doesn't apply
 */
function runRule(string $rule, BillableItem $item): ?array
{
    $item = BillableItem::query()->with(['sourceClient', 'locations'])->findOrFail($item->id);
    $context = EvaluationContext::for(new Illuminate\Database\Eloquent\Collection([$item]));
    $instance = app($rule);

    return $instance->appliesTo($item, $context) ? $instance->evaluate($item, $context) : null;
}

/**
 * @param  list<BlockerViolation>|null  $violations
 * @return list<string|null>
 */
function violationFields(?array $violations): array
{
    return array_map(static fn (BlockerViolation $violation): ?string => $violation->field, $violations ?? []);
}

it('passes a hire that meets every rule', function (string $rule): void {
    expect(runRule($rule, readyHire()))->toBeIn([[], null]);
})->with([
    EconomicConnectionFailed::class, SettingsIncomplete::class, BeforeCutOver::class, StatusNotImportable::class,
    AmountInvalid::class, CurrencyNotEnabled::class, CustomerNotLinked::class, AdhocRecipientMissing::class,
    TripScopeUnresolved::class, MerchantChargeUnanswered::class,
]);

it('fails a hire that breaks the rule, on the right field', function (string $rule, Closure $break, array $fields): void {
    $item = readyHire();
    $break($item);

    $violations = runRule($rule, $item);

    expect($violations)->not->toBeEmpty()
        ->and(violationFields($violations))->toBe($fields)
        ->and(array_unique(array_map(static fn (BlockerViolation $violation): string => $violation->type->value, $violations ?? [])))->toBe([app($rule)->type()->value]);
})->with([
    '1 no agreement' => [EconomicConnectionFailed::class, fn (): array => [CustomerMapping::query()->delete(), EconomicAgreement::query()->delete()], [null]],
    '1 invalid token' => [EconomicConnectionFailed::class, fn () => EconomicAgreement::query()->first()?->update(['status' => AgreementStatus::Invalid]), [null]],
    '2 no layout' => [SettingsIncomplete::class, fn () => app(InvoicingSettings::class)->fill(['default_layout_number' => null])->save(), [null]],
    '2 no product' => [SettingsIncomplete::class, fn () => app(InvoicingSettings::class)->fill(['product_domestic' => ''])->save(), [null]],
    '2 no cut-over' => [SettingsIncomplete::class, fn (BillableItem $item) => Source::query()->whereKey($item->source_id)->update(['cut_over_date' => null]), [null]],
    '3 moved later' => [BeforeCutOver::class, fn (BillableItem $item) => Source::query()->whereKey($item->source_id)->update(['cut_over_date' => '2026-12-02']), ['item.service_started_at']],
    '4 list narrowed' => [StatusNotImportable::class, fn (BillableItem $item) => $item->update(['status_in_source' => 'No Show']), ['item.status_in_source']],
    '5 null' => [AmountInvalid::class, fn (BillableItem $item) => $item->update(['amount_minor' => null]), ['pricing.full_revenue_inc_tax']],
    '5 zero' => [AmountInvalid::class, fn (BillableItem $item) => $item->update(['amount_minor' => 0]), ['pricing.full_revenue_inc_tax']],
    '6 not enabled' => [CurrencyNotEnabled::class, fn (BillableItem $item) => $item->update(['currency' => 'GBP']), ['pricing.currency']],
    '7 no mapping' => [CustomerNotLinked::class, fn (BillableItem $item) => $item->sourceClient->customerMappings()->delete(), ['client.code']],
    '7 invalidated mapping' => [CustomerNotLinked::class, fn (BillableItem $item) => $item->sourceClient->customerMappings()->update(['invalidated_at' => now(), 'invalidated_reason' => 'Barred.']), ['client.code']],
    '8 no recipient' => [AdhocRecipientMissing::class, fn (BillableItem $item) => $item->sourceClient->update(['is_adhoc' => true]), ['invoice.recipient_name']],
    '9 one per unresolved address' => [TripScopeUnresolved::class, function (BillableItem $item): void {
        $item->update(['trip_scope' => TripScope::Unresolved, 'trip_scope_method' => null]);
        ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 0, 'address' => 'Somewhere 1', 'country_code' => null]);
        ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 1, 'address' => 'As directed', 'is_placeholder' => true, 'country_code' => null]);
        ItemLocation::factory()->create(['billable_item_id' => $item->id, 'sequence' => 2, 'address' => 'Elsewhere 2', 'country_code' => null]);
    }, ['locations.0.address', 'locations.2.address']],
    '9 no real address' => [TripScopeUnresolved::class, fn (BillableItem $item) => $item->update(['trip_scope' => TripScope::Unresolved, 'trip_scope_method' => null]), [null]],
    '10 unanswered' => [MerchantChargeUnanswered::class, fn (BillableItem $item) => $item->sourceClient->update(['may_pay_by_link' => true]), ['pricing.merchant_charge']],
]);

it('applies only where its guard says', function (string $rule, Closure $outside): void {
    $item = readyHire();
    $outside($item);

    expect(runRule($rule, $item))->toBeNull();
})->with([
    'ad hoc rule: not an ad hoc client' => [AdhocRecipientMissing::class, fn (): null => null],
    'merchant rule: client may not pay by link' => [MerchantChargeUnanswered::class, fn (): null => null],
    'country rule: scope resolved' => [TripScopeUnresolved::class, fn (): null => null],
    'cut-over rule: no cut-over (settings rule blocks instead)' => [BeforeCutOver::class, fn (BillableItem $item) => Source::query()->whereKey($item->source_id)->update(['cut_over_date' => null])],
    'currency rule: no agreement (connection rule blocks instead)' => [CurrencyNotEnabled::class, fn (): array => [CustomerMapping::query()->delete(), EconomicAgreement::query()->delete()]],
]);

it('takes the pickup date in the display time zone for the cut-over, as at ingest', function (): void {
    // 23:30 UTC on 31 October is 00:30 on 1 November in Copenhagen: on the cut-over day.
    $item = readyHire(['service_started_at' => '2026-10-31 23:30:00']);

    expect(runRule(BeforeCutOver::class, $item))->toBe([]);
});

it('passes an ad hoc hire once its recipient is named, and a link client once answered', function (): void {
    $adhoc = readyHire(['recipient_name' => 'Jane Doe'], ['is_adhoc' => true]);
    $byLink = readyHire([], ['may_pay_by_link' => true]);
    MerchantChargeDecision::factory()->declined()->create(['source_id' => $byLink->source_id, 'external_ref' => $byLink->external_ref]);

    expect(runRule(AdhocRecipientMissing::class, $adhoc))->toBe([])
        ->and(runRule(MerchantChargeUnanswered::class, $byLink))->toBe([]);
});

it('does not block on currency before the agreement\'s currencies were ever refreshed, and says so once', function (): void {
    Log::spy();
    $first = readyHire(['currency' => 'GBP']);
    $second = readyHire(['currency' => 'GBP']);
    EconomicAgreement::query()->first()?->update(['currencies' => null, 'currencies_refreshed_at' => null]);
    app()->forgetInstance(CurrencyNotEnabled::class);
    app()->singleton(CurrencyNotEnabled::class);

    expect(runRule(CurrencyNotEnabled::class, $first))->toBe([])
        ->and(runRule(CurrencyNotEnabled::class, $second))->toBe([]);
    Log::shouldHaveReceived('warning')->once();
});

it('names the missing settings in the reader\'s language', function (): void {
    $blocker = new App\Models\ItemBlocker([
        'type' => App\Enums\BlockerType::SettingsIncomplete,
        'message_key' => 'Settings are incomplete: :missing.',
        'message_params' => ['missing' => 'vat_zone, cut_over_date'],
        'context' => ['missing' => ['vat_zone', 'cut_over_date']],
    ]);

    app()->setLocale('da');

    expect($blocker->message())->toBe('Indstillingerne er ufuldstændige: Momszone, Skæringsdato.');
});
