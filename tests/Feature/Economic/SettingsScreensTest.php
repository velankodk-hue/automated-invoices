<?php

declare(strict_types=1);

use App\Enums\AgreementStatus;
use App\Enums\AuditEvent;
use App\Livewire\Settings\ApiLogs;
use App\Livewire\Settings\EconomicConnection;
use App\Livewire\Settings\InvoicingDefaults;
use App\Models\ApiLog;
use App\Models\EconomicAgreement;
use App\Settings\InvoicingSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
});

function economicAudit(AuditEvent $event): ?Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->first();
}

/**
 * The reference lists from the test company, and customer $customerNumber (null: none exists).
 */
function fakeEconomicReference(?int $customerNumber = 111): void
{
    Http::fake([
        'restapi.e-conomic.com/layouts*' => economicResponse('layouts'),
        'restapi.e-conomic.com/payment-terms*' => economicResponse('payment-terms'),
        'restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones'),
        'restapi.e-conomic.com/products*' => economicResponse('products'),
        'restapi.e-conomic.com/customers/*' => $customerNumber === null
            ? economicResponse('customer-not-found', 404)
            : Http::response([...economicJson('customer-created'), 'customerNumber' => $customerNumber]),
    ]);
}

describe('e-conomic connection', function (): void {
    it('shows "not connected" without an agreement', function (): void {
        config(['economic.agreement_grant_token' => null]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->assertSee(__('Not connected'))
            ->assertSee(__('Connect'))
            ->assertDontSee(__('Test connection'));
    });

    it('connects with a token that GET /self accepts, without ever rendering the token', function (): void {
        $token = 'brand-new-grant-token-123';
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);
        $admin = superAdmin();

        $component = Livewire::actingAs($admin)->test(EconomicConnection::class)
            ->call('openConnect')
            ->set('grantToken', $token)
            ->call('connect')
            ->assertHasNoErrors()
            ->assertSet('grantToken', '')
            ->assertSet('showConnect', false)
            ->assertDispatched('toast')
            ->assertSee('Din virksomhed')
            ->assertSee('2477189')
            ->assertDontSee($token);

        expect(json_encode($component->snapshot))->not->toContain($token);

        Http::assertSent(fn (Request $request): bool => $request->header('X-AgreementGrantToken') === [$token]);

        $agreement = EconomicAgreement::query()->sole();
        expect($agreement)
            ->name->toBe('Din virksomhed')
            ->agreement_number->toBe(2477189)
            ->grant_token->toBe($token)
            ->status->toBe(AgreementStatus::Connected)
            ->verified_at->not->toBeNull()
            ->and($agreement->getRawOriginal('grant_token'))->not->toContain($token);

        $audit = economicAudit(AuditEvent::EconomicConnected);
        expect($audit?->causer_id)->toBe($admin->id)
            ->and($audit?->properties->toArray())->toEqual(['agreement_number' => 2477189, 'name' => 'Din virksomhed'])
            ->and(json_encode($audit?->properties))->not->toContain($token);
    });

    it('records a replaced token as such', function (): void {
        EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('grantToken', 'replacement-token')
            ->call('connect')
            ->assertHasNoErrors();

        expect(EconomicAgreement::query()->sole()->grant_token)->toBe('replacement-token')
            ->and(economicAudit(AuditEvent::EconomicTokenReplaced))->not->toBeNull();
    });

    it('stores nothing when e-conomic rejects the token', function (): void {
        Http::fake(['restapi.e-conomic.com/self' => Http::response(['message' => 'Unauthorized'], 401)]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('grantToken', 'wrong-token')
            ->call('connect')
            ->assertHasErrors(['grantToken' => __('e-conomic rejected this grant token. Check that it belongs to this app and has not been revoked.')])
            ->assertSet('grantToken', '');

        expect(EconomicAgreement::query()->exists())->toBeFalse();
    });

    it('refuses a production agreement outside production', function (): void {
        config(['economic.production_agreements' => [2477189]]);
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('grantToken', 'production-token')
            ->call('connect')
            ->assertHasErrors('grantToken');

        expect(EconomicAgreement::query()->exists())->toBeFalse();
    });

    it('refuses a token for another agreement once invoices exist', function (): void {
        $agreement = EconomicAgreement::factory()->create(['agreement_number' => 1111111]);
        App\Models\Invoice::factory()->create(['economic_agreement_id' => $agreement->id]);
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('grantToken', 'other-agreement-token')
            ->call('connect')
            ->assertHasErrors('grantToken');

        expect($agreement->refresh()->agreement_number)->toBe(1111111);
    });

    it('refuses a token for another agreement once clients are linked', function (): void {
        $agreement = EconomicAgreement::factory()->create(['agreement_number' => 1111111]);
        App\Models\CustomerMapping::factory()->create(['economic_agreement_id' => $agreement->id]);
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('grantToken', 'other-agreement-token')
            ->call('connect')
            ->assertHasErrors('grantToken');

        expect($agreement->refresh()->agreement_number)->toBe(1111111);
    });

    it('tests the connection and marks it verified', function (): void {
        $this->freezeTime();
        $agreement = EconomicAgreement::factory()->invalid()->create(['agreement_number' => 2477189, 'verified_at' => now()->subDay()]);
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('testConnection')
            ->assertDispatched('toast', tone: 'done');

        expect($agreement->refresh())
            ->status->toBe(AgreementStatus::Connected)
            ->last_error->toBeNull()
            ->verified_at->toEqual(now())
            ->and(economicAudit(AuditEvent::EconomicConnectionTested)?->properties->get('result'))->toBe('ok');
    });

    it('marks the agreement invalid when the token is rejected', function (): void {
        $agreement = EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
        Http::fake(['restapi.e-conomic.com/self' => Http::response(['message' => 'The token was revoked'], 401)]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('testConnection')
            ->assertDispatched('toast', tone: 'danger')
            ->assertSee(__('Invalid'))
            ->assertSee('The token was revoked');

        expect($agreement->refresh()->status)->toBe(AgreementStatus::Invalid)
            ->and(economicAudit(AuditEvent::EconomicConnectionTested)?->properties->get('result'))->toBe('failed');
    });

    it('keeps the status when e-conomic is down', function (): void {
        config(['economic.limits.background.retries' => 0]);
        $agreement = EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
        Http::fake(['restapi.e-conomic.com/self' => Http::response('', 503)]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)->call('testConnection');

        expect($agreement->refresh())
            ->status->toBe(AgreementStatus::Connected)
            ->last_error->not->toBeNull();
    });

    it('disconnects by deleting the token', function (): void {
        $agreement = EconomicAgreement::factory()->create();

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('confirmDisconnect', true)
            ->call('disconnect')
            ->assertSet('confirmDisconnect', false)
            ->assertSee(__('Revoked'));

        expect($agreement->refresh())
            ->grant_token->toBeNull()
            ->status->toBe(AgreementStatus::Revoked)
            ->and(economicAudit(AuditEvent::EconomicDisconnected))->not->toBeNull();
    });
});

describe('invoicing defaults', function (): void {
    /** @return array<string, string|bool> */
    function validDefaults(): array
    {
        return [
            'layout' => '21',
            'paymentTerms' => '1',
            'vatZone' => '2',
            'productInternational' => '1002',
            'productDomestic' => '1008',
            'productMerchantCharge' => '1007',
            'adhocCustomerNumber' => '111',
            'merchantChargeRate' => '2.5',
            'autoLinkCustomers' => false,
            'missedRunAlertHours' => '24',
        ];
    }

    it('fills the dropdowns from e-conomic', function (): void {
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertSee('21 · DK. std. m. bankoplys. 1.8')
            ->assertSee('1 · Netto 8 dage')
            ->assertSee('2 · EU')
            ->assertSee('1007 · Merchant Service Charge')
            ->assertSet('merchantChargeRate', '4');
    });

    it('saves valid defaults, storing the rate in basis points, and audits the change', function (): void {
        fakeEconomicReference();
        $admin = superAdmin();

        Livewire::actingAs($admin)->test(InvoicingDefaults::class)
            ->fill(validDefaults())
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $settings = app(InvoicingSettings::class);
        $settings->refresh();
        expect($settings)
            ->default_layout_number->toBe(21)
            ->default_payment_terms_number->toBe(1)
            ->default_vat_zone_number->toBe(2)
            ->merchant_charge_rate_bps->toBe(250)
            ->auto_link_customers->toBeFalse()
            ->missed_run_alert_hours->toBe(24);

        $audit = economicAudit(AuditEvent::InvoicingSettingsChanged);
        expect($audit?->causer_id)->toBe($admin->id)
            ->and($audit?->properties->get('old'))->toMatchArray(['default_layout_number' => null, 'merchant_charge_rate_bps' => 400])
            ->and($audit?->properties->get('new'))->toMatchArray(['default_layout_number' => 21, 'merchant_charge_rate_bps' => 250])
            ->and($audit?->properties->get('new'))->not->toHaveKey('product_international');
    });

    it('rejects values that do not exist in e-conomic', function (): void {
        fakeEconomicReference(customerNumber: null);

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->fill([...validDefaults(), 'layout' => '19', 'productDomestic' => '9999', 'adhocCustomerNumber' => '555'])
            ->call('save')
            ->assertHasErrors([
                'default_layout_number' => __('Layout :number no longer exists in e-conomic.', ['number' => 19]),
                'product_domestic' => __('Product :number no longer exists in e-conomic.', ['number' => '9999']),
                'adhoc_customer_number' => __('Customer :number no longer exists in e-conomic.', ['number' => 555]),
            ]);

        expect(app(InvoicingSettings::class)->default_layout_number)->toBeNull();
    });

    it('rejects a rate that is not a percentage with at most two decimals', function (string $rate, string $message): void {
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->fill([...validDefaults(), 'merchantChargeRate' => $rate])
            ->call('save')
            ->assertHasErrors(['merchant_charge_rate' => $message]);
    })->with([
        'too many decimals' => ['4.125', 'Enter a percentage such as 4 or 2.5.'],
        'not a number' => ['four', 'Enter a percentage such as 4 or 2.5.'],
        'over 100' => ['101', 'The rate can be at most 100%.'],
    ]);

    it('flags a saved value that no longer exists in e-conomic', function (): void {
        $settings = app(InvoicingSettings::class);
        $settings->default_layout_number = 19;
        $settings->save();
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertHasErrors(['default_layout_number' => __('Layout :number no longer exists in e-conomic.', ['number' => 19])])
            ->assertSee(__(':value (not in e-conomic)', ['value' => '19']));
    });

    it('reloads the lists from e-conomic on refresh', function (): void {
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->call('refreshReferenceData')
            ->assertDispatched('toast');

        Http::assertSentCount(10);
    });

    it('asks to connect e-conomic first', function (): void {
        config(['economic.agreement_grant_token' => null]);

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertSee(__('e-conomic is not connected'));

        Http::assertNothingSent();
    });
});

describe('API log', function (): void {
    it('filters by outcome and shows the sanitised bodies in the sheet', function (): void {
        $ok = ApiLog::factory()->create(['endpoint' => '/vat-zones', 'status_code' => 200]);
        $rejected = ApiLog::factory()->create([
            'endpoint' => '/invoices/drafts',
            'method' => 'POST',
            'status_code' => 400,
            'request_body' => ['customer' => ['customerNumber' => 999999]],
            'response_body' => ['message' => 'Validation failed. 1 error found.'],
            'remote_log_id' => 'a68a213b1efaa41c-KHI',
        ]);

        Livewire::actingAs(superAdmin())->test(ApiLogs::class)
            ->assertSee('/vat-zones')
            ->set('outcomeFilter', 'client')
            ->assertDontSee('/vat-zones')
            ->assertSee('/invoices/drafts')
            ->call('openLog', $rejected->id)
            ->assertSet('showSheet', true)
            ->assertSee('999999')
            ->assertSee('Validation failed. 1 error found.')
            ->assertSee('a68a213b1efaa41c-KHI');

        expect($ok->exists)->toBeTrue();
    });

    it('filters by date in the display time zone', function (): void {
        ApiLog::factory()->create(['endpoint' => '/old', 'created_at' => '2026-12-01 12:00:00']);
        ApiLog::factory()->create(['endpoint' => '/recent', 'created_at' => '2026-12-11 23:30:00']);

        Livewire::actingAs(superAdmin())->test(ApiLogs::class)
            ->set('from', '2026-12-12')
            ->assertSee('/recent')
            ->assertDontSee('/old');
    });
});

it('refuses every e-conomic settings action without settings.manage', function (Closure $action): void {
    $action(userWithRole(App\Enums\Role::Billing));
})->throws(Illuminate\Auth\Access\AuthorizationException::class)->with([
    'connect' => [fn (App\Models\User $user) => app(App\Actions\Economic\ConnectEconomicAgreement::class)->handle($user, 'token')],
    'test' => [fn (App\Models\User $user) => app(App\Actions\Economic\TestEconomicConnection::class)->handle($user)],
    'disconnect' => [fn (App\Models\User $user) => app(App\Actions\Economic\DisconnectEconomicAgreement::class)->handle($user)],
    'refresh' => [fn (App\Models\User $user) => app(App\Actions\Economic\RefreshEconomicReferenceData::class)->handle($user)],
    'save defaults' => [fn (App\Models\User $user) => app(App\Actions\Economic\UpdateInvoicingSettings::class)->handle($user, [])],
]);

describe('commands', function (): void {
    it('pings e-conomic and counts the reference data', function (): void {
        fakeEconomicReference();
        Http::fake([
            'restapi.e-conomic.com/self' => economicResponse('self'),
            'restapi.e-conomic.com/currencies*' => economicResponse('currencies'),
            'restapi.e-conomic.com/customer-groups*' => economicResponse('customer-groups'),
        ]);

        $this->artisan('economic:ping')
            ->expectsOutputToContain('Connected to agreement 2477189: Din virksomhed')
            ->assertSuccessful();
    });

    it('fails the ping when e-conomic rejects the tokens', function (): void {
        Http::fake(['restapi.e-conomic.com/self' => Http::response(['message' => 'Unauthorized'], 401)]);

        $this->artisan('economic:ping')
            ->expectsOutputToContain('EconomicAuthenticationException')
            ->assertFailed();
    });

    it('fails the ping when nothing is connected', function (): void {
        config(['economic.agreement_grant_token' => null]);

        $this->artisan('economic:ping')->assertFailed();
    });

    it('lists the reference data', function (): void {
        fakeEconomicReference();

        $this->artisan('economic:reference')
            ->expectsOutputToContain('DK. std. m. bankoplys. 1.8')
            ->expectsOutputToContain('Merchant Service Charge')
            ->assertSuccessful();
    });
});
