<?php

declare(strict_types=1);

use App\Actions\Economic\RefreshAgreementCurrencies;
use App\Blockers\BlockerEngine;
use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Events\EconomicConnectionChanged;
use App\Events\InvoicingSettingsUpdated;
use App\Events\SourceUpdated;
use App\Jobs\RecheckBlockersJob;
use App\Jobs\RefreshAgreementCurrenciesJob;
use App\Models\EconomicAgreement;
use App\Models\ItemBlocker;
use App\Models\Source;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('re-checks the open hires a settings, source or connection change can affect', function (Closure $event, Closure $uniqueId): void {
    $source = blockerWorld();
    Queue::fake([RecheckBlockersJob::class]);

    // As the actions do: inside a transaction, so the after-commit event goes out on commit.
    DB::transaction(fn () => event($event($source)));

    Queue::assertPushed(RecheckBlockersJob::class, fn (RecheckBlockersJob $job): bool => $job->uniqueId() === $uniqueId($source));
})->with([
    'invoicing defaults' => [fn (): object => new InvoicingSettingsUpdated, fn (): string => 'all'],
    'source' => [fn (Source $source): object => new SourceUpdated($source), fn (Source $source): string => 'source:'.$source->id],
    'connection' => [fn (): object => new EconomicConnectionChanged('connected'), fn (): string => 'all'],
]);

it('re-checks every open hire each night', function (): void {
    $events = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->description);

    expect($events)->toContain(RecheckBlockersJob::class)
        ->and($events)->toContain(RefreshAgreementCurrenciesJob::class);
});

it('stores the agreement\'s currencies and re-checks hires when they change, so a newly enabled currency unblocks', function (): void {
    $item = readyHire(['currency' => 'GBP']);
    app(BlockerEngine::class)->evaluate([$item->id]);
    expect($item->refresh()->status)->toBe(ItemStatus::Blocked);
    Http::preventStrayRequests();
    Http::fake(['*/currencies*' => Http::response(['collection' => [['code' => 'DKK', 'name' => 'Danish krone'], ['code' => 'EUR', 'name' => 'Euro'], ['code' => 'GBP', 'name' => 'Pound']], 'pagination' => ['results' => 3]])]);

    $codes = app(RefreshAgreementCurrencies::class)->handle(EconomicAgreement::query()->sole());

    expect($codes)->toBe(['DKK', 'EUR', 'GBP'])
        ->and(EconomicAgreement::query()->sole()->currencies_refreshed_at)->not->toBeNull()
        ->and($item->refresh()->status)->toBe(ItemStatus::Queued)
        ->and(ItemBlocker::query()->where('type', BlockerType::CurrencyNotEnabled)->whereNull('resolved_at')->exists())->toBeFalse();
});

it('fetches the currencies after connecting and on "Refresh from e-conomic", in the queue', function (): void {
    Queue::fake([RefreshAgreementCurrenciesJob::class]);
    EconomicAgreement::factory()->create();

    app(App\Actions\Economic\RefreshEconomicReferenceData::class)->handle(superAdmin());

    Queue::assertPushed(RefreshAgreementCurrenciesJob::class);
});

it('skips the daily currency refresh while e-conomic is disconnected', function (): void {
    Http::preventStrayRequests();
    EconomicAgreement::factory()->revoked()->create();

    (new RefreshAgreementCurrenciesJob)->handle(app(RefreshAgreementCurrencies::class));

    expect(EconomicAgreement::query()->sole()->currencies)->toBeNull();
});

it('fires the settings and source events from their actions, only when something changed', function (): void {
    $source = blockerWorld();
    Http::fake([
        'restapi.e-conomic.com/layouts*' => economicResponse('layouts'),
        'restapi.e-conomic.com/payment-terms*' => economicResponse('payment-terms'),
        'restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones'),
        'restapi.e-conomic.com/customer-groups*' => economicResponse('customer-groups'),
        'restapi.e-conomic.com/products*' => economicResponse('products'),
        'restapi.e-conomic.com/customers/*' => economicResponse('customer-created'),
    ]);
    Event::fake([InvoicingSettingsUpdated::class, SourceUpdated::class]);
    $admin = superAdmin();
    $sourceInput = [
        'is_active' => $source->is_active,
        'default_currency' => $source->default_currency,
        'importable_statuses' => $source->importable_statuses,
        'import_window_days' => $source->import_window_days,
        'cut_over_date' => $source->cut_over_date?->toDateString(),
        'duplicate_check_until' => null,
    ];

    app(App\Actions\Ingest\UpdateSource::class)->handle($admin, $source, $sourceInput);
    Event::assertNotDispatched(SourceUpdated::class);

    app(App\Actions\Ingest\UpdateSource::class)->handle($admin, $source, [...$sourceInput, 'import_window_days' => 7]);
    Event::assertDispatched(SourceUpdated::class);

    app(App\Actions\Economic\UpdateInvoicingSettings::class)->handle($admin, [
        'default_layout_number' => 21, 'default_payment_terms_number' => 1, 'default_vat_zone_number' => 2, 'customer_group_number' => 1,
        'product_international' => '1002', 'product_domestic' => '1008', 'product_merchant_charge' => '1007',
        'adhoc_customer_number' => 99999, 'merchant_charge_rate' => '4', 'auto_link_customers' => false, 'missed_run_alert_hours' => 26,
    ]);
    Event::assertDispatched(InvoicingSettingsUpdated::class);
});

it('re-checks after a connection test only when the status changes', function (): void {
    Http::preventStrayRequests();
    $agreement = EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
    Event::fake([EconomicConnectionChanged::class]);
    $test = app(App\Actions\Economic\TestEconomicConnection::class);

    Http::fake(['restapi.e-conomic.com/self' => Http::sequence()->push(economicJson('self'))->push(['message' => 'Unauthorized'], 401)]);
    $test->handle(superAdmin());
    Event::assertNotDispatched(EconomicConnectionChanged::class);

    try {
        $test->handle(superAdmin());
    } catch (App\Services\Economic\Exceptions\EconomicException) {
        // The test reports the failure; the event is what matters here.
    }

    expect($agreement->refresh()->status)->toBe(App\Enums\AgreementStatus::Invalid);
    Event::assertDispatched(EconomicConnectionChanged::class, fn (EconomicConnectionChanged $event): bool => $event->reason === 'invalid');
});

it('checks a few hires at once and queues a larger selection', function (): void {
    $items = collect(range(1, 51))->map(fn (): int => readyHire()->id)->all();
    Queue::fake([RecheckBlockersJob::class]);
    $recheck = app(App\Actions\Items\RecheckItems::class);

    expect($recheck->handle(userWithRole(App\Enums\Role::Viewer), array_slice($items, 0, 50)))->toBeTrue();
    Queue::assertNothingPushed();

    expect($recheck->handle(userWithRole(App\Enums\Role::Viewer), $items))->toBeFalse();
    Queue::assertPushed(RecheckBlockersJob::class);
});

it('re-checks open hires from the command and reports each one', function (): void {
    readyHire(['external_ref' => 'H1699']);
    readyHire(['external_ref' => 'H1720', 'amount_minor' => null]);

    $this->artisan('blockers:recheck')
        ->expectsOutputToContain('amount_invalid')
        ->expectsOutputToContain('Checked 2, blocked 1, queued 1')
        ->assertSuccessful();

    $this->artisan('blockers:recheck', ['--item' => 'h1699'])
        ->expectsOutputToContain('Checked 1, blocked 0, queued 1')
        ->assertSuccessful();
});
