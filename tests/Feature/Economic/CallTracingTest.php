<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Livewire\Settings\EconomicConnection;
use App\Models\ApiLog;
use App\Models\EconomicAgreement;
use App\Services\Economic\Resources\SelfApi;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
    // Its own call; tested in Blockers\TriggersTest.
    Queue::fake([App\Jobs\RefreshAgreementCurrenciesJob::class]);
    Http::fake([
        'restapi.e-conomic.com/self' => economicResponse('self'),
        'restapi.e-conomic.com/layouts*' => economicResponse('layouts'),
        'restapi.e-conomic.com/payment-terms*' => economicResponse('payment-terms'),
        'restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones'),
        'restapi.e-conomic.com/products*' => economicResponse('products'),
        'restapi.e-conomic.com/currencies*' => economicResponse('currencies'),
        'restapi.e-conomic.com/customer-groups*' => economicResponse('customer-groups'),
        'restapi.e-conomic.com/customers/*' => economicResponse('customer-created'),
    ]);
});

it('records the signed-in user on the calls their action made', function (): void {
    EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
    $admin = superAdmin();

    Livewire::actingAs($admin)->test(EconomicConnection::class)->call('testConnection');

    expect(ApiLog::query()->pluck('user_id')->all())->toBe([$admin->id]);
});

it('records no user for calls made by a command', function (): void {
    $this->artisan('economic:ping')->assertSuccessful();

    expect(ApiLog::query()->count())->toBeGreaterThan(1)
        ->and(ApiLog::query()->whereNotNull('user_id')->exists())->toBeFalse();
});

it('records no user for calls made by a job, even one run inside a signed-in request', function (): void {
    $this->actingAs(superAdmin());

    // A queued closure on the sync queue: it runs inside this request, through the queue events.
    dispatch(function (SelfApi $self): void {
        $self->get();
    });

    expect(ApiLog::query()->sole()->user_id)->toBeNull();
});

it('links the audit entries of actions that call e-conomic to their calls', function (string $event, Closure $act): void {
    EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
    $admin = superAdmin();
    ApiLog::factory()->create(['correlation_id' => fake()->uuid()]);

    $act($admin);

    $correlationId = Activity::query()->where('event', $event)->sole()->properties?->get('correlation_id');
    expect($correlationId)->toBeString()
        ->and(ApiLog::query()->where('correlation_id', $correlationId)->count())->toBeGreaterThan(0)
        ->and(ApiLog::query()->where('correlation_id', '!=', $correlationId)->count())->toBe(1);
})->with([
    'connect' => [AuditEvent::EconomicTokenReplaced->value, fn (App\Models\User $user) => app(App\Actions\Economic\ConnectEconomicAgreement::class)->handle($user, 'new-token')],
    'test' => [AuditEvent::EconomicConnectionTested->value, fn (App\Models\User $user) => app(App\Actions\Economic\TestEconomicConnection::class)->handle($user)],
    'invoicing defaults' => [AuditEvent::InvoicingSettingsChanged->value, fn (App\Models\User $user) => app(App\Actions\Economic\UpdateInvoicingSettings::class)->handle($user, [
        'default_layout_number' => '21', 'default_payment_terms_number' => '1', 'default_vat_zone_number' => '2', 'customer_group_number' => '1',
        'product_international' => '1002', 'product_domestic' => '1008', 'product_merchant_charge' => '1007',
        'adhoc_customer_number' => '111', 'merchant_charge_rate' => '2.5', 'auto_link_customers' => false, 'missed_run_alert_hours' => '24',
    ])],
]);

it('keeps the correlation id out of entries that make no call', function (): void {
    EconomicAgreement::factory()->create();

    app(App\Actions\Economic\DisconnectEconomicAgreement::class)->handle(superAdmin());

    expect(Activity::query()->where('event', AuditEvent::EconomicDisconnected->value)->sole()->properties?->has('correlation_id'))->toBeFalse();
});
