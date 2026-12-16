<?php

declare(strict_types=1);

use App\Enums\AgreementStatus;
use App\Enums\AuditEvent;
use App\Livewire\Settings\ApiLogs;
use App\Livewire\Settings\EconomicConnection;
use App\Livewire\Settings\InvoicingDefaults;
use App\Models\ApiLog;
use App\Models\EconomicAgreement;
use App\Services\Economic\EconomicReferenceData;
use App\Settings\InvoicingSettings;
use Illuminate\Http\Client\Request;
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
        'restapi.e-conomic.com/customer-groups*' => economicResponse('customer-groups'),
        'restapi.e-conomic.com/products*' => economicResponse('products'),
        'restapi.e-conomic.com/customers/*' => $customerNumber === null
            ? economicResponse('customer-not-found', 404)
            : Http::response([...economicJson('customer-created'), 'customerNumber' => $customerNumber]),
    ]);
}

describe('e-conomic connection', function (): void {
    beforeEach(function (): void {
        confirmPasswordInSession();
    });

    it('shows "not connected" without an agreement', function (): void {
        config(['economic.agreement_grant_token' => null]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->assertSee(__('Not connected'))
            ->assertSee(__('Connect company e-conomic account'))
            ->assertSee(__('This connection is shared by everyone who uses the app and by background jobs. Replacing it affects all users immediately.'))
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
        Queue::assertPushed(App\Jobs\RefreshAgreementCurrenciesJob::class);

        $audit = economicAudit(AuditEvent::EconomicConnected);
        expect($audit?->causer_id)->toBe($admin->id)
            ->and($audit?->properties->except('correlation_id')->toArray())->toEqual(['agreement_number' => 2477189, 'name' => 'Din virksomhed'])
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

    it('stores and shows who granted the token', function (): void {
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->set('grantToken', 'brand-new-grant-token-123')
            ->call('connect')
            ->assertSee('Test User (owner@example.test)');

        expect(EconomicAgreement::query()->sole())
            ->granted_by_name->toBe('Test User')
            ->granted_by_email->toBe('owner@example.test');
    });

    it('cuts an over-long e-conomic user name to the column size', function (): void {
        $self = economicJson('self');
        $self['user']['name'] = str_repeat('Æ', 300);
        Http::fake(['restapi.e-conomic.com/self' => Http::response($self)]);

        app(App\Actions\Economic\ConnectEconomicAgreement::class)->handle(superAdmin(), 'brand-new-grant-token-123');

        expect(mb_strlen((string) EconomicAgreement::query()->sole()->granted_by_name))->toBe(255);
    });

    it('refreshes who granted the token when the connection is tested', function (): void {
        $agreement = EconomicAgreement::factory()->create(['agreement_number' => 2477189, 'granted_by_name' => 'Someone Else']);
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)->call('testConnection');

        expect($agreement->refresh())
            ->granted_by_name->toBe('Test User')
            ->granted_by_email->toBe('owner@example.test');
    });

    it('warns which company a replacement token replaces', function (): void {
        EconomicAgreement::factory()->create(['name' => 'Din virksomhed', 'agreement_number' => 2477189]);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->assertSee(__('You are replacing the token for :name (agreement :number).', ['name' => 'Din virksomhed', 'number' => 2477189]));
    });

    describe('switching to another agreement', function (): void {
        beforeEach(function (): void {
            $this->current = EconomicAgreement::factory()->create(['name' => 'Old ApS', 'agreement_number' => 1111111, 'grant_token' => 'old-token', 'currencies' => ['DKK'], 'currencies_refreshed_at' => now()]);
            Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);
        });

        it('asks for the new agreement number and stores nothing yet, without rendering the token', function (): void {
            $component = Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect')
                ->assertHasNoErrors()
                ->assertSet('pendingSwitch', ['number' => 2477189, 'name' => 'Din virksomhed'])
                ->assertSet('grantToken', '')
                ->assertSet('showConnect', true)
                ->assertSee(__('Type :number to switch to :name', ['number' => 2477189, 'name' => 'Din virksomhed']))
                ->assertDontSee('token-for-another-company');

            expect(json_encode($component->snapshot))->not->toContain('token-for-another-company')
                ->and(json_encode(session()->get(EconomicConnection::PENDING_TOKEN_KEY)))->not->toContain('token-for-another-company')
                ->and($this->current->refresh())
                ->agreement_number->toBe(1111111)
                ->grant_token->toBe('old-token');
        });

        it('refuses a wrong agreement number', function (): void {
            Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect')
                ->set('confirmAgreementNumber', '1111111')
                ->call('confirmSwitch')
                ->assertHasErrors('confirmAgreementNumber');

            expect($this->current->refresh()->agreement_number)->toBe(1111111);
        });

        it('switches once the new agreement number is typed, and forgets the pending token', function (): void {
            Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect')
                ->set('confirmAgreementNumber', ' 2477189 ')
                ->call('confirmSwitch')
                ->assertHasNoErrors()
                ->assertSet('pendingSwitch', null)
                ->assertSet('showConnect', false);

            $new = EconomicAgreement::query()->where('agreement_number', 2477189)->sole();

            expect($new->isNot($this->current))->toBeTrue()
                ->and(EconomicAgreement::current()?->is($new))->toBeTrue()
                ->and($new->grant_token)->toBe('token-for-another-company')
                ->and(session()->has(EconomicConnection::PENDING_TOKEN_KEY))->toBeFalse()
                ->and(economicAudit(AuditEvent::AgreementSwitched)?->properties->get('previous_agreement_number'))->toBe(1111111)
                // The old company's currencies must not decide the new one's hires.
                ->and($new->currencies)->toBeNull()
                ->and($new->currencies_refreshed_at)->toBeNull()
                // The old agreement keeps its row, without its token.
                ->and($this->current->refresh())
                ->agreement_number->toBe(1111111)
                ->grant_token->toBeNull()
                ->status->toBe(AgreementStatus::Revoked);
        });

        it('keeps the invoices and client links with the old agreement and leaves every client unlinked on the new one', function (): void {
            $invoice = App\Models\Invoice::factory()->create(['economic_agreement_id' => $this->current->id]);
            $mapping = App\Models\CustomerMapping::factory()->create(['economic_agreement_id' => $this->current->id]);
            $mapping->sourceClient->forceFill(['customer_candidates' => [['number' => 5, 'name' => 'Old company customer']], 'candidates_checked_at' => now()])->save();

            Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect')
                ->set('confirmAgreementNumber', '2477189')
                ->call('confirmSwitch')
                ->assertHasNoErrors();

            $new = EconomicAgreement::current();

            expect($new?->agreement_number)->toBe(2477189)
                ->and($invoice->refresh()->economic_agreement_id)->toBe($this->current->id)
                ->and($mapping->refresh()->invalidated_at)->toBeNull()
                ->and($mapping->economic_agreement_id)->toBe($this->current->id)
                ->and(App\Models\CustomerMapping::query()->where('economic_agreement_id', $new?->id)->exists())->toBeFalse()
                // The suggestions named the old company's customers.
                ->and($mapping->sourceClient->refresh()->customer_candidates)->toBeNull();
        });

        it('asks for the token again once the pending switch has expired', function (): void {
            $component = Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect');

            $this->travel(EconomicConnection::PENDING_TOKEN_SECONDS + 1)->seconds();
            confirmPasswordInSession();

            $component->set('confirmAgreementNumber', '2477189')
                ->call('confirmSwitch')
                ->assertHasErrors('grantToken')
                ->assertSet('pendingSwitch', null);

            expect($this->current->refresh()->agreement_number)->toBe(1111111);
        });

        it('forgets a pending token left behind when the page is opened again', function (): void {
            Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect');

            Livewire::actingAs(superAdmin())->test(EconomicConnection::class);

            expect(session()->has(EconomicConnection::PENDING_TOKEN_KEY))->toBeFalse();
        });

        it('forgets the pending token when the dialog is cancelled', function (): void {
            Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->call('openConnect')
                ->set('grantToken', 'token-for-another-company')
                ->call('connect')
                ->call('closeConnect')
                ->assertSet('pendingSwitch', null);

            expect(session()->has(EconomicConnection::PENDING_TOKEN_KEY))->toBeFalse();
        });

        it('cannot be confirmed by setting the pending switch from the browser', function (): void {
            Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
                ->set('pendingSwitch', ['number' => 2477189, 'name' => 'Din virksomhed']);
        })->throws(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

        it('refuses the switch in the action without the typed number', function (): void {
            expect(fn () => app(App\Actions\Economic\ConnectEconomicAgreement::class)->handle(superAdmin(), 'token-for-another-company'))
                ->toThrow(App\Exceptions\AgreementSwitchNeedsConfirmation::class);

            expect($this->current->refresh()->agreement_number)->toBe(1111111);
        });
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
            ->call('askDisconnect')
            ->assertSet('confirmDisconnect', true)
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
            'customerGroup' => '1',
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

    it('turns automatic drafts on, audits it and queues drafts for the hires already queued', function (): void {
        Queue::fake([App\Jobs\QueueDraftsJob::class, App\Jobs\RefreshAgreementCurrenciesJob::class]);
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertSet('autoCreateDrafts', false)
            ->fill([...validDefaults(), 'autoCreateDrafts' => true, 'headingTemplate' => 'Hire {hire_ref}[ · Your ref: {client_reference}]'])
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(InvoicingSettings::class);
        $settings->refresh();

        expect($settings->auto_create_drafts)->toBeTrue()
            ->and($settings->heading_template)->toBe('Hire {hire_ref}[ · Your ref: {client_reference}]')
            ->and(economicAudit(AuditEvent::InvoicingSettingsChanged)?->properties->get('new'))->toMatchArray(['auto_create_drafts' => true]);
        Queue::assertPushed(App\Jobs\QueueDraftsJob::class, 1);
    });

    it('queues nothing when automatic drafts stay off', function (): void {
        Queue::fake([App\Jobs\QueueDraftsJob::class, App\Jobs\RefreshAgreementCurrenciesJob::class]);
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)->fill(validDefaults())->call('save')->assertHasNoErrors();

        Queue::assertNotPushed(App\Jobs\QueueDraftsJob::class);
    });

    it('refuses a heading template with an unknown placeholder', function (): void {
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->fill([...validDefaults(), 'headingTemplate' => 'Hire {hire_number}'])
            ->call('save')
            ->assertHasErrors(['heading_template']);

        expect(app(InvoicingSettings::class)->heading_template)->toBe('Hire {hire_ref}');
    });

    it('flags a saved value that no longer exists in e-conomic', function (): void {
        $settings = app(InvoicingSettings::class);
        $settings->default_layout_number = 19;
        $settings->save();
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertHasNoErrors()
            ->call('checkDefaults')
            ->assertHasErrors(['default_layout_number' => __('Layout :number no longer exists in e-conomic.', ['number' => 19])])
            ->assertSee(__(':value (not in e-conomic)', ['value' => '19']));
    });

    it('reloads the lists from e-conomic on refresh', function (): void {
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->call('refreshReferenceData')
            ->assertDispatched('toast');

        // 5 lists to render, then on refresh 5 lists again plus the ad hoc customer.
        Http::assertSentCount(11);
    });

    it('opens without calling e-conomic once the lists and the customer are cached', function (): void {
        $settings = app(InvoicingSettings::class);
        $settings->adhoc_customer_number = 111;
        $settings->save();
        fakeEconomicReference();
        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)->call('checkDefaults');
        $warmed = ApiLog::query()->count();

        Http::preventStrayRequests();
        Http::fake();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertSet('checked', false)
            ->call('checkDefaults')
            ->assertSet('checked', true)
            ->assertHasNoErrors();

        Http::assertNothingSent();
        expect(ApiLog::query()->count())->toBe($warmed);
    });

    it('never asks e-conomic while mounting', function (): void {
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertSee(__('Checking the saved values against e-conomic…'));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/customers/'));
    });

    it('caches the ad hoc customer check until Refresh', function (): void {
        $settings = app(InvoicingSettings::class);
        $settings->adhoc_customer_number = 111;
        $settings->save();
        fakeEconomicReference(customerNumber: null);
        $customerCalls = fn (): int => Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/customers/111'))->count();

        $component = Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->call('checkDefaults')
            ->assertHasErrors(['adhoc_customer_number']);
        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)->call('checkDefaults');
        expect($customerCalls())->toBe(1);

        $component->call('refreshReferenceData');
        expect($customerCalls())->toBe(2);
    });

    it('asks e-conomic about the ad hoc customer again on Save', function (): void {
        $settings = app(InvoicingSettings::class);
        $settings->adhoc_customer_number = 111;
        $settings->save();
        fakeEconomicReference(customerNumber: null);
        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->call('checkDefaults')
            ->assertHasErrors(['adhoc_customer_number']);

        // The customer is created in e-conomic meanwhile; the cached "missing" must not block Save.
        Http::swap(new Illuminate\Http\Client\Factory);
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->fill(validDefaults())
            ->call('save')
            ->assertHasNoErrors();
    });

    it('does not flag a field the user changed before the check came back', function (): void {
        $settings = app(InvoicingSettings::class);
        $settings->default_layout_number = 19;
        $settings->save();
        fakeEconomicReference();

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->set('layout', '21')
            ->call('checkDefaults')
            ->assertHasNoErrors(['default_layout_number']);
    });

    it('does not check again when the lists could not be loaded', function (): void {
        Http::fake(['restapi.e-conomic.com/*' => Http::response(['message' => 'down'], 500)]);

        Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class)
            ->assertDontSeeHtml('wire:init="checkDefaults"')
            ->assertDontSee(__('Checking the saved values against e-conomic…'));
    });

    it('lets only settings managers run the check', function (): void {
        fakeEconomicReference();
        $component = Livewire::actingAs(superAdmin())->test(InvoicingDefaults::class);
        $this->actingAs(userWithRole(App\Enums\Role::Viewer));

        $component->call('checkDefaults')->assertForbidden();
    });

    it('renders at once from a warm cache and defers on a cold one', function (): void {
        fakeEconomicReference();
        $settingsPage = fn () => $this->actingAs(superAdmin())->get(route('settings', ['tab' => 'invoicing']));

        $settingsPage()->assertOk()->assertSee(__('Loading the invoicing defaults…'));

        $referenceData = app(EconomicReferenceData::class);
        $referenceData->layouts();
        $referenceData->paymentTerms();
        $referenceData->vatZones();
        $referenceData->customerGroups();
        $referenceData->products();

        $settingsPage()->assertOk()
            ->assertDontSee(__('Loading the invoicing defaults…'))
            ->assertSee(__('Refresh from e-conomic'));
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

it('keeps the grant token masked, with a username that names the agreement', function (): void {
    confirmPasswordInSession();
    config(['economic.agreement_grant_token' => null]);

    $html = Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
        ->set('showConnect', true)
        ->html();

    expect(preg_match('/<input[^>]*\sid="grant-token"[^>]*>/', $html, $input))->toBe(1)
        ->and($input[0])->toContain('type="password"')
        ->and($input[0])->toContain('data-1p-ignore')
        ->and($html)->toContain('name="token-label" value="e-conomic agreement"');
});
