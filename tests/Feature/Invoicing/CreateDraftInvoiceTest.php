<?php

declare(strict_types=1);

use App\Actions\Invoicing\CreateDraftInvoice;
use App\Actions\Invoicing\RetryInvoices;
use App\Blockers\BlockerEngine;
use App\Enums\AgreementStatus;
use App\Enums\BlockerType;
use App\Enums\ConfigSource;
use App\Enums\DraftOutcome;
use App\Enums\InvoiceStatus;
use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Enums\TripScope;
use App\Jobs\CreateDraftInvoiceJob;
use App\Models\ApiLog;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\MerchantChargeDecision;
use App\Services\Economic\Exceptions\EconomicUnavailableException;
use App\Settings\InvoicingSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Http::preventStrayRequests();
    // The shared per-second budget would otherwise fill up, as faked sleeps don't move the clock.
    Sleep::fake(syncWithCarbon: true);
    blockerWorld();
});

function createDraft(BillableItem $item, bool $manual = true): DraftOutcome
{
    return app(CreateDraftInvoice::class)->handle($item->id, $manual);
}

describe('the happy path', function (): void {
    it('creates a domestic draft with 1008, the hire ref in references.other and the heading', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft()]]);

        expect(createDraft($item))->toBe(DraftOutcome::Created);

        Http::assertSent(function (Request $request): bool {
            if ($request->method() !== 'POST') {
                return false;
            }

            expect($request->data())
                ->references->toBe(['other' => 'H1699'])
                ->notes->toBe(['heading' => 'Hire H1699'])
                ->customer->toBe(['customerNumber' => 112])
                ->and($request->data()['lines'])->toHaveCount(1)
                ->and($request->data()['lines'][0]['product'])->toBe(['productNumber' => '1008'])
                ->and($request->body())->toContain('"unitNetPrice":135.00');

            return true;
        });

        $invoice = $item->refresh()->invoice;

        expect($item->status)->toBe(ItemStatus::DraftCreated)
            ->and($invoice->status)->toBe(InvoiceStatus::DraftCreated)
            ->and($invoice->economic_draft_number)->toBe(1)
            ->and($invoice->net_minor)->toBe(13_500)
            ->and($invoice->expected_net_minor)->toBe(13_500)
            ->and($invoice->due_date?->toDateString())->toBe('2026-12-20')
            ->and($invoice->data_hash)->toBe($item->data_hash)
            ->and($invoice->heading)->toBe('Hire H1699')
            ->and($invoice->total_mismatch_at)->toBeNull()
            ->and($invoice->vat_unexpected_at)->toBeNull()
            ->and($invoice->invoice_date->toDateString())->toBe(now('Europe/Copenhagen')->toDateString());
    });

    it('creates an international draft with 1002', function (): void {
        $item = queuedHire(['trip_scope' => TripScope::International]);
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft()]]);

        createDraft($item);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->data()['lines'][0]['product'] === ['productNumber' => '1002']);
        expect($item->refresh()->invoice->lines->pluck('product_number')->all())->toBe(['1002']);
    });

    it('adds the 4% payment link charge: 100.00 becomes 104.00', function (): void {
        $item = queuedHire(['amount_minor' => 10_000], ['may_pay_by_link' => true], before: fn (BillableItem $item) => MerchantChargeDecision::factory()->create([
            'source_id' => $item->source_id,
            'external_ref' => $item->external_ref,
            'applies' => true,
            'rate_bps' => 400,
        ]));
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft(net: '104.00')]]);

        createDraft($item);

        Http::assertSent(function (Request $request): bool {
            if ($request->method() !== 'POST') {
                return false;
            }

            expect(array_map(fn (array $line): string => $line['product']['productNumber'], $request->data()['lines']))->toBe(['1008', '1007'])
                ->and($request->body())->toContain('"unitNetPrice":100.00')->toContain('"unitNetPrice":4.00');

            return true;
        });

        expect($item->refresh()->invoice)
            ->expected_net_minor->toBe(10_400)
            ->net_minor->toBe(10_400)
            ->total_mismatch_at->toBeNull();
    });

    it('uses the customer\'s own VAT zone and payment terms, and the default layout when it has none', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [[...economicCustomer(112), 'vatZone' => ['vatZoneNumber' => 1], 'paymentTerms' => ['paymentTermsNumber' => 3]]],
            'byReference' => [noDrafts()],
            'post' => [economicDraft()],
        ]);

        createDraft($item);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->data()['recipient']['vatZone'] === ['vatZoneNumber' => 1]
            && $request->data()['paymentTerms'] === ['paymentTermsNumber' => 3]
            && $request->data()['layout'] === ['layoutNumber' => 21]);

        expect($item->refresh()->invoice)
            ->vat_zone_number->toBe(1)->vat_zone_source->toBe(ConfigSource::Customer)
            ->payment_terms_number->toBe(3)->payment_terms_source->toBe(ConfigSource::Customer)
            ->layout_number->toBe(21)->layout_source->toBe(ConfigSource::Default);
    });

    it('sends the linked customer\'s name and address as the recipient', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [[...economicCustomer(112), 'address' => 'Vesterbrogade 1', 'zip' => '1620', 'city' => 'København V', 'country' => 'Danmark', 'layout' => ['layoutNumber' => 19]]],
            'byReference' => [noDrafts()],
            'post' => [economicDraft()],
        ]);

        createDraft($item);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->data()['recipient'] === ['name' => 'Flux Tours', 'address' => 'Vesterbrogade 1', 'zip' => '1620', 'city' => 'København V', 'country' => 'Denmark', 'vatZone' => ['vatZoneNumber' => 2]]
            && $request->data()['layout'] === ['layoutNumber' => 19]);

        expect($item->refresh()->invoice)->recipient_country_code->toBe('DK')->layout_source->toBe(ConfigSource::Customer);
    });

    it('sends the ad hoc hire\'s own recipient to the ad hoc customer', function (): void {
        $item = queuedHire([
            'recipient_name' => 'Jane Doe',
            'recipient_street' => 'Karl Johans gate 1',
            'recipient_zip' => '0154',
            'recipient_city' => 'Oslo',
            'recipient_country_code' => 'NO',
        ], ['is_adhoc' => true], customer: 111);
        fakeEconomicDrafts(['customer' => [economicCustomer(111, 'Adhoc Clients')], 'byReference' => [noDrafts()], 'post' => [economicDraft(customer: 111)]]);

        createDraft($item);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->data()['customer'] === ['customerNumber' => 111]
            && $request->data()['recipient'] === ['name' => 'Jane Doe', 'address' => 'Karl Johans gate 1', 'zip' => '0154', 'city' => 'Oslo', 'country' => 'Norway', 'vatZone' => ['vatZoneNumber' => 2]]);

        expect($item->refresh()->invoice)->recipient_name->toBe('Jane Doe')->customer_name->toBe('Adhoc Clients');
    });

    it('logs every call with the invoice as its target, in order: customer, reference, POST', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft()]]);

        createDraft($item);
        $invoice = $item->refresh()->invoice;

        expect(ApiLog::query()->orderBy('id')->get()->map(fn (ApiLog $log): string => $log->method.' '.strtok($log->endpoint, '?').' '.$log->loggable_type.':'.$log->loggable_id)->all())->toBe([
            'GET /customers/112 '.Invoice::class.':'.$invoice->id,
            'GET /invoices/drafts '.Invoice::class.':'.$invoice->id,
            'POST /invoices/drafts '.Invoice::class.':'.$invoice->id,
        ]);
    });
});

describe('never two drafts', function (): void {
    it('asks e-conomic for the reference before the first POST too', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [draftsFound(economicDraft(number: 7))]]);

        expect(createDraft($item))->toBe(DraftOutcome::Adopted)
            ->and(postCount())->toBe(0)
            ->and($item->refresh()->invoice->economic_draft_number)->toBe(7)
            ->and($item->status)->toBe(ItemStatus::DraftCreated);
    });

    it('adopts the draft after a timeout on the POST, with exactly one POST', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [economicCustomer(112)],
            'byReference' => [noDrafts(), draftsFound(economicDraft(number: 9))],
            'post' => [fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out')],
        ]);

        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class)
            ->and($item->refresh()->status)->toBe(ItemStatus::CreatingDraft)
            ->and($item->invoice->attempts)->toBe(1);

        expect(createDraft($item))->toBe(DraftOutcome::Adopted)
            ->and(postCount())->toBe(1)
            ->and($item->refresh()->invoice->economic_draft_number)->toBe(9);
    });

    it('adopts a draft posted by a worker that was killed before it stored the answer', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [draftsFound(economicDraft(number: 11))], 'post' => [economicDraft(number: 11)]]);
        // The POST went through, then the worker died: nothing after it was stored, and the
        // invoice still says 0 attempts.
        $item->transitionTo(ItemStatus::CreatingDraft);
        Invoice::factory()->for($item, 'billableItem')->create([
            'status' => InvoiceStatus::Creating,
            'reference' => 'H1699',
            'currency' => 'EUR',
            'economic_customer_number' => 112,
            'expected_net_minor' => 13_500,
            'attempts' => 0,
        ]);
        app(App\Services\Economic\Resources\DraftInvoicesApi::class)->create(
            app(App\Services\Invoicing\DraftInvoiceBuilder::class)->payload($item->invoice()->sole(), app(App\Actions\Invoicing\BuildInvoiceLines::class)->handle($item)),
        );

        expect(createDraft($item))->toBe(DraftOutcome::Adopted)
            ->and(postCount())->toBe(1)
            ->and($item->refresh()->invoice->economic_draft_number)->toBe(11)
            ->and($item->status)->toBe(ItemStatus::DraftCreated);
    });

    it('blocks the hire when a draft with our reference has other data', function (array $draft): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [draftsFound($draft)]]);

        expect(createDraft($item))->toBe(DraftOutcome::Blocked)
            ->and(postCount())->toBe(0);

        $item->refresh();
        $blocker = $item->openBlockers()->sole();

        expect($item->status)->toBe(ItemStatus::Blocked)
            ->and($item->invoice->status)->toBe(InvoiceStatus::Failed)
            ->and($blocker->type)->toBe(BlockerType::EconomicRejected)
            ->and($blocker->context)->toMatchArray(['draft_number' => 5, 'reason' => 'a draft with this reference already exists with different data']);
    })->with([
        'another customer' => [fn (): array => economicDraft(number: 5, customer: 999)],
        'another total' => [fn (): array => economicDraft(number: 5, net: '99.00')],
    ]);

    it('has stored the attempt before the POST leaves', function (): void {
        $item = queuedHire();
        $seen = null;
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [function () use ($item, &$seen) {
            $seen = Illuminate\Support\Facades\DB::table('invoices')->where('billable_item_id', $item->id)->first(['attempts', 'last_attempt_at']);

            return Http::response(economicDraft(), 201);
        }]]);

        createDraft($item);

        expect($seen?->attempts)->toBe(1)->and($seen?->last_attempt_at)->not->toBeNull();
    });

    it('adopts its own draft after a timeout even when the customer was barred since', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [economicCustomer(112), economicCustomer(112, barred: true)],
            'byReference' => [noDrafts(), draftsFound(economicDraft(number: 9))],
            'post' => [fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out')],
        ]);
        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);

        expect(createDraft($item))->toBe(DraftOutcome::Adopted)
            ->and(postCount())->toBe(1)
            ->and($item->refresh()->status)->toBe(ItemStatus::DraftCreated);
    });

    it('blocks a retry when our draft was booked meanwhile, without a second POST', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [economicCustomer(112)],
            'byReference' => [noDrafts()],
            'booked' => [['collection' => [['bookedInvoiceNumber' => 20001, 'references' => ['other' => 'H1699']]], 'pagination' => ['results' => 1]]],
            'post' => [fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out')],
        ]);
        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);

        expect(createDraft($item))->toBe(DraftOutcome::Blocked)
            ->and(postCount())->toBe(1)
            ->and($item->refresh()->openBlockers()->sole()->context)->toMatchArray(['booked_number' => 20001]);
    });

    it('fails a resumed draft whose agreement is no longer the current one, sending nothing', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out')]]);
        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);
        $calls = ApiLog::query()->count();
        // Another company connected meanwhile: it becomes the current agreement.
        EconomicAgreement::factory()->create(['currencies' => ['EUR'], 'verified_at' => now()->addMinute()]);

        expect(createDraft($item))->toBe(DraftOutcome::Failed)
            ->and(ApiLog::query()->count())->toBe($calls)
            ->and($item->refresh()->status)->toBe(ItemStatus::Failed)
            ->and($item->invoice->errorMessage())->toContain('H1699');
    });

    it('adopts its own draft after a timeout when e-conomic\'s total differs but the lines are ours', function (): void {
        $item = queuedHire();
        $draft = [...economicDraft(number: 9, net: '134.00'), 'lines' => [['product' => ['productNumber' => '1008'], 'quantity' => 1, 'unitNetPrice' => 135]]];
        fakeEconomicDrafts([
            'customer' => [economicCustomer(112)],
            'byReference' => [noDrafts(), draftsFound(economicDraft(number: 9, net: '134.00'))],
            'draft' => [$draft],
            'post' => [fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out')],
        ]);
        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);

        expect(createDraft($item))->toBe(DraftOutcome::Adopted)
            ->and(postCount())->toBe(1)
            ->and($item->refresh()->invoice->total_mismatch_at)->not->toBeNull()
            ->and($item->invoice->net_minor)->toBe(13_400);
    });

    it('blocks a retry when the draft with our reference has other lines or another customer', function (array $found, array $lines): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [economicCustomer(112)],
            'byReference' => [noDrafts(), draftsFound($found)],
            'draft' => [[...$found, 'lines' => $lines]],
            'post' => [fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out')],
        ]);
        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);

        expect(createDraft($item))->toBe(DraftOutcome::Blocked)
            ->and(postCount())->toBe(1)
            ->and($item->refresh()->openBlockers()->sole()->type)->toBe(BlockerType::EconomicRejected);
    })->with([
        'other price' => [fn (): array => economicDraft(number: 9, net: '134.00'), [['product' => ['productNumber' => '1008'], 'quantity' => 1, 'unitNetPrice' => 134]]],
        'other product' => [fn (): array => economicDraft(number: 9, net: '134.00'), [['product' => ['productNumber' => '1002'], 'quantity' => 1, 'unitNetPrice' => 135]]],
        'other customer' => [fn (): array => economicDraft(number: 9, customer: 999), [['product' => ['productNumber' => '1008'], 'quantity' => 1, 'unitNetPrice' => 135]]],
    ]);

    it('uses the source\'s reference prefix on the draft and when looking for it', function (): void {
        $item = queuedHire();
        $item->source->forceFill(['reference_prefix' => 'SRC2'])->save();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft(ref: 'SRC2-H1699')]]);

        expect(createDraft($item))->toBe(DraftOutcome::Created);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && str_contains(urldecode($request->url()), 'references.other$eq:SRC2-H1699'));
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request->data()['references'] === ['other' => 'SRC2-H1699']);
        expect($item->refresh()->invoice->reference)->toBe('SRC2-H1699');
    });

    it('keeps the plain hire ref for a source without a prefix', function (): void {
        expect(App\Models\Source::factory()->make(['reference_prefix' => null])->invoiceReference('H1699'))->toBe('H1699');
    });

    it('keeps a person\'s request apart from a waiting automatic job', function (): void {
        Queue::fake();
        $item = queuedHire();

        CreateDraftInvoiceJob::dispatch($item->id);
        CreateDraftInvoiceJob::dispatch($item->id, manual: true);

        Queue::assertPushed(CreateDraftInvoiceJob::class, 2);
    });

    it('queues one job per hire', function (): void {
        Queue::fake();
        $item = queuedHire();

        CreateDraftInvoiceJob::dispatch($item->id);
        CreateDraftInvoiceJob::dispatch($item->id);

        Queue::assertPushed(CreateDraftInvoiceJob::class, 1);
        Queue::assertPushedOn('economic', CreateDraftInvoiceJob::class);
    });

    it('does nothing while another worker holds the hire', function (): void {
        $item = queuedHire();
        Http::fake();
        $lock = Cache::lock('draft-invoice:'.$item->id, 60);
        $lock->get();

        expect(createDraft($item))->toBe(DraftOutcome::Skipped);
        Http::assertNothingSent();
        expect($item->refresh()->status)->toBe(ItemStatus::Queued);

        $lock->release();
    });
});

describe('e-conomic says no', function (): void {
    it('blocks with economic_rejected and e-conomic\'s message on a 400, without retrying', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicResponse('error-validation', 400)]]);

        expect(createDraft($item))->toBe(DraftOutcome::Blocked)
            ->and(postCount())->toBe(1);

        $item->refresh();
        $blocker = $item->openBlockers()->sole();

        expect($item->status)->toBe(ItemStatus::Blocked)
            ->and($item->open_blocker_count)->toBe(1)
            ->and($item->invoice->status)->toBe(InvoiceStatus::Failed)
            ->and($blocker->type)->toBe(BlockerType::EconomicRejected)
            ->and($blocker->context['log_id'] ?? null)->not->toBeNull()
            ->and($blocker->message())->toStartWith('e-conomic refused the draft:');
    });

    it('raises rule 11 and blocks when the customer is barred or gone', function (Closure $customer): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [$customer()]]);

        expect(createDraft($item))->toBe(DraftOutcome::Blocked)
            ->and(postCount())->toBe(0);

        $item->refresh();

        expect($item->status)->toBe(ItemStatus::Blocked)
            ->and($item->invoice->status)->toBe(InvoiceStatus::Failed)
            ->and($item->openBlockers()->sole()->type)->toBe(BlockerType::CustomerInvalidInEconomic);
    })->with([
        'barred' => [fn (): array => economicCustomer(112, barred: true)],
        'not found' => [fn (): GuzzleHttp\Promise\PromiseInterface => economicResponse('customer-not-found', 404)],
    ]);

    it('marks the agreement invalid on a 401 and puts the hire back without counting the attempt', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [Http::response(['message' => 'Unauthorized'], 401)]]);

        expect(createDraft($item))->toBe(DraftOutcome::Requeued);

        $item->refresh();

        expect(EconomicAgreement::query()->sole()->status)->toBe(AgreementStatus::Invalid)
            ->and($item->invoice->status)->toBe(InvoiceStatus::Pending)
            ->and($item->invoice->attempts)->toBe(0)
            ->and($item->status)->toBe(ItemStatus::Blocked)
            ->and($item->openBlockers->pluck('type')->all())->toContain(BlockerType::EconomicConnectionFailed);
    });

    it('retries after a 5xx and then creates the draft', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts([
            'customer' => [economicCustomer(112)],
            'byReference' => [noDrafts()],
            'post' => [Http::response(['message' => 'Service unavailable'], 503), economicDraft()],
        ]);

        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);
        expect(createDraft($item))->toBe(DraftOutcome::Created)
            ->and($item->refresh()->status)->toBe(ItemStatus::DraftCreated)
            ->and($item->invoice->attempts)->toBe(2);
    });

    it('fails the hire when the tries are used up, and the nightly check leaves it failed', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [Http::response([], 503)]]);

        expect(fn (): DraftOutcome => createDraft($item))->toThrow(EconomicUnavailableException::class);
        new CreateDraftInvoiceJob($item->id)->failed(new EconomicUnavailableException('e-conomic answered HTTP 503.', 503));

        $item->refresh();

        expect($item->status)->toBe(ItemStatus::Failed)
            ->and($item->retry_required_at)->not->toBeNull()
            ->and($item->invoice->status)->toBe(InvoiceStatus::Failed)
            ->and($item->invoice->last_error)->toBe('e-conomic answered HTTP 503.')
            ->and($item->invoice->errorMessage())->toBe(__(CreateDraftInvoice::MESSAGES['unavailable_status'], ['status' => '503']));

        app()->setLocale('da');
        expect($item->invoice->errorMessage())->toStartWith('e-conomic svarede HTTP 503');
        app()->setLocale('en');

        app(BlockerEngine::class)->evaluate([$item->id]);

        expect($item->refresh()->status)->toBe(ItemStatus::Failed);
    });

    it('queues a failed hire again on Retry and creates the draft', function (): void {
        Queue::fake([CreateDraftInvoiceJob::class]);
        $item = queuedHire();
        $item->transitionTo(ItemStatus::CreatingDraft);
        $item->transitionTo(ItemStatus::Failed);

        $queued = app(RetryInvoices::class)->handle(userWithRole(Role::Billing), [$item->id]);

        expect($queued)->toBe([$item->id])
            ->and($item->refresh()->status)->toBe(ItemStatus::Queued)
            ->and($item->retry_required_at)->toBeNull();
        Queue::assertPushed(CreateDraftInvoiceJob::class, fn (CreateDraftInvoiceJob $job): bool => $job->itemId === $item->id && $job->manual);
    });

    it('clears the e-conomic rejection on Retry', function (): void {
        Queue::fake([CreateDraftInvoiceJob::class]);
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicResponse('error-validation', 400)]]);
        createDraft($item);

        app(RetryInvoices::class)->handle(userWithRole(Role::Billing), [$item->id]);

        expect($item->refresh()->status)->toBe(ItemStatus::Queued)
            ->and($item->openBlockers()->count())->toBe(0);
    });

    it('refuses Retry without invoices.retry', function (): void {
        $item = queuedHire();

        expect(fn () => app(RetryInvoices::class)->handle(userWithRole(Role::Viewer), [$item->id]))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    });
});

describe('the second guard', function (): void {
    it('sends nothing when the hire changed after it was queued', function (Closure $change): void {
        $item = queuedHire();
        Http::fake();
        $change($item);

        expect(createDraft($item))->toBe(DraftOutcome::Skipped);
        Http::assertNothingSent();
        expect($item->refresh()->status)->not->toBe(ItemStatus::CreatingDraft)
            ->and($item->invoice)->toBeNull();
    })->with([
        'route not resolved' => [fn (BillableItem $item) => DB::table('billable_items')->where('id', $item->id)->update(['trip_scope_resolved_at' => null])],
        'duplicate check pending' => [fn (BillableItem $item) => $item->source->forceFill(['duplicate_check_until' => now()->addMonth()->toDateString()])->save()],
        'a new blocker' => [fn (BillableItem $item) => DB::table('billable_items')->where('id', $item->id)->update(['amount_minor' => null])],
    ]);

    it('sends nothing while the safety switch is off, unless a person asked', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft()]]);

        expect(createDraft($item, manual: false))->toBe(DraftOutcome::Skipped);
        Http::assertNothingSent();

        $settings = app(InvoicingSettings::class);
        $settings->auto_create_drafts = true;
        $settings->save();

        expect(createDraft($item, manual: false))->toBe(DraftOutcome::Created);
    });
});

describe('totals', function (): void {
    it('keeps the draft but flags a total that differs from ours', function (): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft(net: '134.00')]]);

        createDraft($item);

        expect($item->refresh()->status)->toBe(ItemStatus::DraftCreated)
            ->and($item->invoice->total_mismatch_at)->not->toBeNull()
            ->and($item->invoice->net_minor)->toBe(13_400)
            ->and($item->invoice->expected_net_minor)->toBe(13_500);
    });

    it('keeps the draft but flags VAT that e-conomic added', function (string $vat, bool $flagged): void {
        $item = queuedHire();
        fakeEconomicDrafts(['customer' => [economicCustomer(112)], 'byReference' => [noDrafts()], 'post' => [economicDraft(vat: $vat)]]);

        createDraft($item);

        expect($item->refresh()->status)->toBe(ItemStatus::DraftCreated)
            ->and($item->invoice->vat_unexpected_at !== null)->toBe($flagged)
            ->and($item->invoice->gross_minor)->toBe($item->invoice->net_minor + $item->invoice->vat_minor);
    })->with([
        'VAT 33.75' => ['33.75', true],
        'no VAT' => ['0.00', false],
    ]);
});
