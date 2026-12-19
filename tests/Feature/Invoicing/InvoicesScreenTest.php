<?php

declare(strict_types=1);

use App\Actions\Invoicing\MarkDraftChangeReviewed;
use App\Actions\Invoicing\UpdateDraftInEconomic;
use App\Enums\AuditEvent;
use App\Enums\InvoiceStatus;
use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Livewire\Invoices\InvoiceSheet;
use App\Livewire\Pages\Invoices;
use App\Models\ApiLog;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\User;
use App\Settings\InvoicingSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function screenInvoice(array $attributes = [], ?string $ref = null): Invoice
{
    $item = BillableItem::factory()->draftCreated()->create($ref === null ? [] : ['external_ref' => $ref]);

    return Invoice::factory()->draftCreated()->create(['billable_item_id' => $item->id, 'reference' => $item->external_ref, ...$attributes]);
}

function userWithoutRole(): User
{
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();

    return User::factory()->withTwoFactor()->create();
}

describe('the Invoices screen', function (): void {
    it('needs invoices.view', function (): void {
        $this->actingAs(userWithoutRole())->get(route('invoices'))->assertForbidden();
        $this->actingAs(userWithRole(Role::Viewer))->get(route('invoices'))->assertOk();
    });

    it('lists drafts by tab, with counts', function (): void {
        screenInvoice(['economic_draft_number' => 501], 'H50001');
        screenInvoice(['economic_draft_number' => 502, 'total_mismatch_at' => now()], 'H50002');
        screenInvoice(['economic_draft_number' => 503, 'vat_unexpected_at' => now()], 'H50003');
        screenInvoice(['status' => InvoiceStatus::Failed, 'economic_draft_number' => null, 'last_error' => 'e-conomic answered HTTP 503.'], 'H50004');

        $page = Livewire::actingAs(userWithRole(Role::Viewer))->test(Invoices::class)
            ->assertSee('H50001')->assertSee('H50002')->assertDontSee('H50004')
            ->assertSet('counts', ['draft' => 3, 'failed' => 1, 'changed' => 0, 'mismatch' => 1, 'vat' => 1]);

        $page->call('setTab', 'failed')->assertSee('H50004')->assertDontSee('H50001');
        $page->call('setTab', 'mismatch')->assertSee('H50002')->assertDontSee('H50001');
        $page->call('setTab', 'vat')->assertSee('H50003')->assertDontSee('H50002');
    });

    it('lists hires changed after their draft', function (): void {
        $invoice = screenInvoice(ref: 'H50010');
        screenInvoice(ref: 'H50011');
        $invoice->billableItem->forceFill(['changed_after_draft_at' => now()])->save();

        Livewire::actingAs(userWithRole(Role::Viewer))->test(Invoices::class)
            ->call('setTab', 'changed')
            ->assertSee('H50010')->assertDontSee('H50011');
    });

    it('searches by hire ref, draft number and customer, and filters by currency', function (): void {
        screenInvoice(['economic_draft_number' => 701, 'customer_name' => 'Monkfish ApS'], 'H70001');
        screenInvoice(['economic_draft_number' => 702, 'customer_name' => 'Flux Tours', 'currency' => 'DKK'], 'H70002');

        $page = Livewire::actingAs(userWithRole(Role::Viewer))->test(Invoices::class);

        $page->set('search', 'H70001')->assertSee('H70001')->assertDontSee('H70002');
        $page->set('search', '702')->assertSee('H70002')->assertDontSee('H70001');
        $page->set('search', 'monkfish')->assertSee('H70001')->assertDontSee('H70002');
        $page->set('search', '')->set('currency', 'DKK')->assertSee('H70002')->assertDontSee('H70001');
    });

    it('opens the sheet laid out as an invoice, linking to e-conomic in a new tab', function (): void {
        $invoice = screenInvoice(['economic_draft_number' => 42, 'customer_name' => 'Monkfish ApS'], 'H42000');

        Livewire::actingAs(userWithRole(Role::Viewer))->test(InvoiceSheet::class, ['ulid' => $invoice->ulid])
            ->assertSee('Monkfish ApS')
            ->assertSee(__('Open in e-conomic'))
            ->assertSeeHtml('href="'.str_replace('{number}', '42', (string) config('economic.web_draft_url')).'"')
            ->assertSeeHtml('target="_blank"')
            ->assertSeeHtml('href="'.route('invoices.pdf', $invoice).'"');
    });

    it('retries the selected failed invoices', function (): void {
        Illuminate\Support\Facades\Queue::fake([App\Jobs\CreateDraftInvoiceJob::class]);
        $item = queuedHire();
        $item->transitionTo(ItemStatus::CreatingDraft);
        $item->transitionTo(ItemStatus::Failed);
        $invoice = Invoice::factory()->create(['billable_item_id' => $item->id, 'economic_agreement_id' => EconomicAgreement::query()->value('id'), 'status' => InvoiceStatus::Failed]);

        Livewire::actingAs(userWithRole(Role::Billing))->test(Invoices::class)
            ->call('setTab', 'failed')
            ->set('selected', [$invoice->ulid])
            ->call('retrySelected')
            ->assertDispatched('toast');

        expect($item->refresh()->status)->toBe(ItemStatus::Queued);
        Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\CreateDraftInvoiceJob::class, 1);
    });
});

describe('the PDF', function (): void {
    it('downloads the draft PDF from e-conomic, logged against the invoice', function (): void {
        $invoice = screenInvoice(['economic_draft_number' => 42], 'H42000');
        Http::fake(['*/invoices/drafts/42/pdf' => Http::response('%PDF-1.4 test', 200, ['Content-Type' => 'application/pdf'])]);

        $response = $this->actingAs(userWithRole(Role::Viewer))->get(route('invoices.pdf', $invoice));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($response->headers->get('Content-Disposition'))->toContain('draft-42-H42000.pdf')
            ->and($response->getContent())->toBe('%PDF-1.4 test')
            ->and(ApiLog::query()->sole())->loggable_type->toBe(Invoice::class)->loggable_id->toBe($invoice->id);
    });

    it('is refused for a draft of an agreement that is no longer current', function (): void {
        $invoice = screenInvoice(['economic_draft_number' => 42]);
        EconomicAgreement::factory()->create(['verified_at' => now()->addMinute()]);
        Http::fake();

        $this->actingAs(userWithRole(Role::Viewer))->get(route('invoices.pdf', $invoice))->assertStatus(409);
        Http::assertNothingSent();
    });

    it('is forbidden without invoices.view', function (): void {
        $invoice = screenInvoice(['economic_draft_number' => 42]);
        Http::fake();

        $this->actingAs(userWithoutRole())->get(route('invoices.pdf', $invoice))->assertForbidden();
        Http::assertNothingSent();
    });

    it('is not found when there is no draft yet', function (): void {
        $invoice = screenInvoice(['status' => InvoiceStatus::Failed, 'economic_draft_number' => null]);
        Http::fake();

        $this->actingAs(userWithRole(Role::Viewer))->get(route('invoices.pdf', $invoice))->assertNotFound();
        Http::assertNothingSent();
    });

    it('answers 502 when e-conomic cannot deliver it', function (): void {
        $invoice = screenInvoice(['economic_draft_number' => 42]);
        Http::fake(['*' => Http::response(['message' => 'Not found'], 404)]);

        $this->actingAs(userWithRole(Role::Viewer))->get(route('invoices.pdf', $invoice))->assertStatus(502);
    });
});

describe('changed after draft', function (): void {
    beforeEach(function (): void {
        // A new client asks e-conomic for candidates; that has its own tests (Customers).
        Illuminate\Support\Facades\Queue::fake([App\Jobs\FindCustomerCandidatesJob::class]);
        $this->source = blockerWorld();
        // The duplicate check is its own concern (Duplicates tests); outside its window here.
        $this->source->forceFill(['duplicate_check_until' => null])->save();
        $settings = app(InvoicingSettings::class);
        $settings->auto_link_customers = false;
        $settings->save();
        $this->actor = User::factory()->create();

        sendCdsRecords($this->source, $this->actor, cdsRaw('H1699'));
        $this->item = BillableItem::query()->where('external_ref', 'H1699')->sole();
        CustomerMapping::factory()->create([
            'source_client_id' => $this->item->source_client_id,
            'economic_agreement_id' => EconomicAgreement::query()->value('id'),
            'economic_customer_number' => 112,
        ]);
        DB::table('billable_items')->where('id', $this->item->id)->update([
            'status' => ItemStatus::DraftCreated->value,
            'trip_scope' => 'domestic',
            'trip_scope_resolved_at' => now(),
        ]);
        $this->invoice = Invoice::factory()->draftCreated(1)->create([
            'billable_item_id' => $this->item->id,
            'economic_agreement_id' => EconomicAgreement::query()->value('id'),
            'economic_customer_number' => 112,
            'reference' => 'H1699',
            'currency' => $this->item->currency,
            'net_minor' => $this->item->amount_minor,
            'gross_minor' => $this->item->amount_minor,
            'expected_net_minor' => $this->item->amount_minor,
            'data_hash' => $this->item->data_hash,
        ]);

        sendCdsRecords($this->source, $this->actor, cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 99.0]]));
        expect($this->item->refresh()->changed_after_draft_at)->not->toBeNull();
    });

    it('shows the change as a diff in the sheet', function (): void {
        Livewire::actingAs(userWithRole(Role::Billing))->test(InvoiceSheet::class, ['ulid' => $this->invoice->ulid])
            ->assertSee(__('The source changed this hire after the draft was created. The draft still holds the old data.'))
            ->assertSee(App\Support\Format::money(9900, 'EUR'))
            ->assertSee(__('Update draft in e-conomic'))
            ->assertSee(__('Mark reviewed'));
    });

    it('is marked reviewed with a note, which clears the flag and is audited', function (): void {
        $actor = userWithRole(Role::Billing);

        app(MarkDraftChangeReviewed::class)->handle($actor, $this->invoice, 'Checked in e-conomic, the price stays.');

        $audit = Activity::query()->where('event', AuditEvent::DraftChangeReviewed->value)->sole();

        expect($this->item->refresh()->changed_after_draft_at)->toBeNull()
            ->and($this->invoice->refresh())->change_reviewed_by->toBe($actor->id)->change_review_note->toBe('Checked in e-conomic, the price stays.')
            ->and($audit->subject_id)->toBe($this->item->id)
            ->and($audit->properties->get('changes'))->toHaveCount(1);
    });

    it('needs a note and invoices.retry to mark it reviewed', function (): void {
        expect(fn () => app(MarkDraftChangeReviewed::class)->handle(userWithRole(Role::Billing), $this->invoice, '  '))->toThrow(ValidationException::class)
            ->and(fn () => app(MarkDraftChangeReviewed::class)->handle(userWithRole(Role::Viewer), $this->invoice, 'ok'))->toThrow(AuthorizationException::class)
            ->and($this->item->refresh()->changed_after_draft_at)->not->toBeNull();
    });

    it('updates the draft in e-conomic with one PUT and takes the new data', function (): void {
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'put' => [economicDraft(net: '99.00')]]);

        app(UpdateDraftInEconomic::class)->handle(userWithRole(Role::Billing), $this->invoice);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/invoices/drafts/1')
            && str_contains($request->body(), '"unitNetPrice":99.00')
            && $request->data()['references'] === ['other' => 'H1699']);

        $this->item->refresh();
        $this->invoice->refresh();

        expect($this->item)->changed_after_draft_at->toBeNull()->amount_minor->toBe(9900)
            ->and($this->invoice)->net_minor->toBe(9900)->expected_net_minor->toBe(9900)->data_hash->toBe($this->item->data_hash)->total_mismatch_at->toBeNull()
            ->and($this->invoice->lines->sum('total_net_minor'))->toBe(9900)
            ->and(ApiLog::query()->where('method', 'PUT')->count())->toBe(1)
            ->and(Activity::query()->where('event', AuditEvent::DraftUpdated->value)->count())->toBe(1);
    });

    it('sends the PUT once on a timeout and asks the person to check e-conomic', function (): void {
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'put' => [fn (): never => throw new ConnectionException('cURL error 28: Operation timed out')]]);

        expect(fn () => app(UpdateDraftInEconomic::class)->handle(userWithRole(Role::Billing), $this->invoice))
            ->toThrow(ValidationException::class, __('e-conomic did not answer, so the update may or may not have been made. Check draft :number in e-conomic before trying again.', ['number' => 1]));

        expect(ApiLog::query()->where('method', 'PUT')->count())->toBe(1)
            ->and($this->item->refresh()->changed_after_draft_at)->not->toBeNull()
            ->and($this->invoice->refresh()->net_minor)->toBe(8500);
    });

    it('says nothing was sent when e-conomic is busy', function (): void {
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'put' => [Http::response(['message' => 'Too many requests'], 429, ['Retry-After' => '1'])]]);

        expect(fn () => app(UpdateDraftInEconomic::class)->handle(userWithRole(Role::Billing), $this->invoice))
            ->toThrow(ValidationException::class, __('e-conomic is busy, so nothing was sent. Try again in a minute.'));
        expect($this->item->refresh()->changed_after_draft_at)->not->toBeNull();
    });

    it('keeps the flag when a newer change arrives during the PUT', function (): void {
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'put' => [function () {
            sendCdsRecords($this->source, $this->actor, cdsRaw('H1699', ['report_row' => ['fullRevenueIncTax' => 120.0]]));

            return Http::response(economicDraft(net: '99.00'));
        }]]);

        expect(app(UpdateDraftInEconomic::class)->handle(userWithRole(Role::Billing), $this->invoice))->toBeTrue();

        $this->item->refresh();

        expect($this->item->changed_after_draft_at)->not->toBeNull()
            ->and($this->item->latest_amount_minor)->toBe(12000)
            ->and($this->invoice->refresh()->net_minor)->toBe(9900);
    });

    it('refuses to update a draft of an agreement that is no longer current', function (): void {
        EconomicAgreement::factory()->create(['currencies' => ['EUR'], 'verified_at' => now()->addMinute()]);
        Http::fake();

        expect(fn () => app(UpdateDraftInEconomic::class)->handle(userWithRole(Role::Billing), $this->invoice))
            ->toThrow(ValidationException::class, __('This draft belongs to an e-conomic agreement that is no longer connected.'));
        Http::assertNothingSent();
    });

    it('is not offered when the route changed', function (): void {
        sendCdsRecords($this->source, $this->actor, cdsRaw('H1699', ['hire' => ['dropoff_address' => 'Nyhavn 1, 1051 København K, Denmark'], 'report_row' => ['fullRevenueIncTax' => 99.0]]));
        Http::fake();

        expect(fn () => app(UpdateDraftInEconomic::class)->handle(userWithRole(Role::Billing), $this->invoice))->toThrow(ValidationException::class);
        Http::assertNothingSent();
    });
});

/**
 * Sends one raw CDS record as a run of its own, as the MCP tools would.
 *
 * @param  array<string, mixed>  $raw
 */
function sendCdsRecords(App\Models\Source $source, User $actor, array $raw): void
{
    /** @var array{hire: array{hire_ref: string}} $raw */
    app(IngestPipeline::class)->receive($source, $actor, new RunData((string) Str::uuid(), 1, 1), [['external_ref' => $raw['hire']['hire_ref'], 'raw' => $raw]]);
}
