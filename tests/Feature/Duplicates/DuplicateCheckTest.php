<?php

declare(strict_types=1);

use App\Actions\Blockers\OverrideBlocker;
use App\Actions\Duplicates\IndexEconomicInvoices;
use App\Actions\Duplicates\QueueDuplicateChecks;
use App\Actions\Duplicates\RequestDuplicateCheck;
use App\Blockers\BlockerEngine;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\EconomicInvoiceKind;
use App\Enums\ItemStatus;
use App\Jobs\CheckDuplicateInvoiceJob;
use App\Jobs\IndexEconomicInvoicesJob;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Models\EconomicInvoiceText;
use App\Models\ItemBlocker;
use App\Services\Invoicing\EconomicInvoiceIndex;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    Sleep::fake(syncWithCarbon: true);
    $this->source = blockerWorld();
    $this->source->forceFill(['cut_over_date' => '2026-11-01', 'duplicate_check_until' => '2026-12-31'])->save();
    $this->agreement = EconomicAgreement::query()->sole();
});

/**
 * One e-conomic invoice as its own GET returns it, built on the test company's draft sample.
 *
 * @param  list<string>  $lines  line descriptions
 * @return array<string, mixed>
 */
function economicInvoice(EconomicInvoiceKind $kind, int $number, array $lines, ?string $otherRef = null): array
{
    $invoice = economicJson('draft');
    unset($invoice['draftInvoiceNumber']);
    $invoice[$kind === EconomicInvoiceKind::Draft ? 'draftInvoiceNumber' : 'bookedInvoiceNumber'] = $number;
    $invoice['references'] = $otherRef === null ? [] : ['other' => $otherRef];
    $invoice['lines'] = array_map(fn (string $text): array => [...economicJson('draft')['lines'][0], 'description' => $text], $lines);

    return $invoice;
}

/**
 * e-conomic holding these invoices (number => invoice), by kind.
 *
 * @param  array<int, array<string, mixed>>  $booked
 * @param  array<int, array<string, mixed>>  $drafts
 */
function fakeEconomicInvoices(array $booked = [], array $drafts = []): void
{
    // Http::fake stubs are first-match: the stub reads the lists, so a later call changes them.
    app()->instance('test.economic-invoices', [EconomicInvoiceKind::Booked->value => $booked, EconomicInvoiceKind::Draft->value => $drafts]);

    Http::fake(function (Request $request) {
        $lists = app('test.economic-invoices');

        if (preg_match('#/invoices/(booked|drafts)(?:/(\d+))?(?:\?|$)#', $request->url(), $match) !== 1) {
            return Http::response(['message' => 'unexpected'], 500);
        }

        $invoices = $lists[$match[1] === 'drafts' ? 'draft' : 'booked'];

        if (isset($match[2])) {
            return isset($invoices[(int) $match[2]]) ? Http::response($invoices[(int) $match[2]]) : economicResponse('customer-not-found', 404);
        }

        $field = $match[1] === 'drafts' ? 'draftInvoiceNumber' : 'bookedInvoiceNumber';

        return Http::response([
            'collection' => array_map(fn (int $number): array => [$field => $number], array_keys($invoices)),
            'pagination' => ['results' => count($invoices)],
        ]);
    });
}

function runIndex(EconomicAgreement $agreement): void
{
    while (! app(IndexEconomicInvoices::class)->handle($agreement)) {
        // one step per call, as the job does
    }
}

function hireInWindow(array $attributes = []): BillableItem
{
    return readyHire(['external_ref' => 'H1699', 'booking_ref' => 'B1237', 'service_started_at' => '2026-12-01 09:00:00', ...$attributes]);
}

it('indexes booked invoices and drafts with their line texts, and records the run', function (): void {
    fakeEconomicInvoices(
        booked: [501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['01-12 Airport → Hotel · H1699'])],
        drafts: [7 => economicInvoice(EconomicInvoiceKind::Draft, 7, ['Transfer'], otherRef: 'H1700')],
    );

    runIndex($this->agreement);

    expect(EconomicInvoiceText::query()->where('kind', EconomicInvoiceKind::Booked)->sole())
        ->invoice_number->toBe(501)
        ->customer_number->toBe(112)
        ->net_amount_minor->toBe(13500)
        ->search_text->toContain('H1699')
        ->and(EconomicInvoiceText::query()->where('kind', EconomicInvoiceKind::Draft)->sole()->search_text)->toContain('H1700')
        ->and(app(EconomicInvoiceIndex::class)->state($this->agreement))->toMatchArray(['running' => false, 'fetched' => 2, 'total' => 2, 'last_count' => 2])
        ->and(app(EconomicInvoiceIndex::class)->isFresh($this->agreement))->toBeTrue();
});

it('fetches a booked invoice once, but drafts on every run, and drops drafts gone from e-conomic', function (): void {
    fakeEconomicInvoices(booked: [501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['x'])], drafts: [7 => economicInvoice(EconomicInvoiceKind::Draft, 7, ['y'])]);
    runIndex($this->agreement);

    fakeEconomicInvoices(booked: [501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['x'])]);
    runIndex($this->agreement);

    // The second run fetched nothing: 501 was known and the draft is gone.
    expect(app(EconomicInvoiceIndex::class)->state($this->agreement)['last_count'])->toBe(0)
        ->and(EconomicInvoiceText::query()->pluck('invoice_number')->all())->toBe([501]);
});

it('matches the hire ref or the booking ref as a whole word only, and never the app\'s own invoices', function (): void {
    fakeEconomicInvoices(booked: [
        501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['Transfer H16990']),
        502 => economicInvoice(EconomicInvoiceKind::Booked, 502, ['Booking b1237, airport']),
        503 => economicInvoice(EconomicInvoiceKind::Booked, 503, ['Transfer H1699']),
    ]);
    runIndex($this->agreement);
    App\Models\Invoice::factory()->create(['economic_agreement_id' => $this->agreement->id, 'economic_draft_number' => null, 'economic_booked_number' => 503]);

    $matches = app(EconomicInvoiceIndex::class)->search($this->agreement, ['H1699', 'B1237']);

    expect(array_map(fn (array $match): array => [$match['invoice']->invoice_number, $match['ref']], $matches))->toBe([[502, 'B1237']]);
});

it('keeps a hire inside the window received until its check ran, then raises rule 12 on a match', function (): void {
    fakeEconomicInvoices(booked: [501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['01-12 Airport → Hotel · H1699'])]);
    $hire = hireInWindow();

    app(BlockerEngine::class)->evaluate([$hire->id]);
    expect($hire->refresh()->status)->toBe(ItemStatus::Received);

    runIndex($this->agreement);
    new CheckDuplicateInvoiceJob($hire->id)->handle(app(App\Actions\Duplicates\CheckDuplicateInvoice::class));

    $blocker = ItemBlocker::query()->where('billable_item_id', $hire->id)->sole();
    expect($hire->refresh())->status->toBe(ItemStatus::Blocked)->duplicate_checked_at->not->toBeNull()
        ->and($blocker->type)->toBe(BlockerType::PossibleDuplicateInvoice)
        ->and($blocker->context['matches'][0])->toMatchArray(['kind' => 'booked', 'number' => 501, 'date' => '2026-12-12', 'customer_number' => 112, 'amount' => '135.00', 'currency' => 'EUR', 'matched_ref' => 'H1699']);
});

it('clears its own blocker when a later check finds nothing, and the hire is queued', function (): void {
    $hire = hireInWindow(['duplicate_checked_at' => now()]);
    app(App\Blockers\RaisedBlockers::class)->raise($hire, BlockerType::PossibleDuplicateInvoice, 'item.external_ref', App\Actions\Duplicates\CheckDuplicateInvoice::MESSAGES['booked'], ['ref' => 'H1699', 'number' => 501, 'date' => '2026-12-12']);
    fakeEconomicInvoices();
    runIndex($this->agreement);

    new CheckDuplicateInvoiceJob($hire->id, manual: true)->handle(app(App\Actions\Duplicates\CheckDuplicateInvoice::class));

    expect(ItemBlocker::query()->sole()->resolution)->toBe(BlockerResolution::AutoCleared)
        ->and($hire->refresh()->status)->toBe(ItemStatus::Queued);
});

it('never checks, or waits for, a hire outside the window or when the source has no window', function (array $source, string $serviceDate): void {
    Queue::fake([CheckDuplicateInvoiceJob::class]);
    $this->source->forceFill($source)->save();
    $hire = hireInWindow(['service_started_at' => $serviceDate]);

    app(QueueDuplicateChecks::class)->handle([$hire->id]);
    app(BlockerEngine::class)->evaluate([$hire->id]);

    Queue::assertNotPushed(CheckDuplicateInvoiceJob::class);
    expect($hire->refresh()->status)->toBe(ItemStatus::Queued);
})->with([
    'after the window' => [['duplicate_check_until' => '2026-11-30'], '2026-12-01 09:00:00'],
    'no window' => [['duplicate_check_until' => null], '2026-12-01 09:00:00'],
]);

it('waits for a stale index: asks for an index run and comes back later', function (): void {
    Queue::fake([IndexEconomicInvoicesJob::class]);
    $hire = hireInWindow();
    $job = new CheckDuplicateInvoiceJob($hire->id)->withFakeQueueInteractions();

    $job->handle(app(App\Actions\Duplicates\CheckDuplicateInvoice::class));

    Queue::assertPushed(IndexEconomicInvoicesJob::class);
    $job->assertReleased(CheckDuplicateInvoiceJob::WAIT_FOR_INDEX);
    expect($hire->refresh()->duplicate_checked_at)->toBeNull();
});

it('lets a super admin override the match with a note', function (): void {
    $hire = hireInWindow(['duplicate_checked_at' => now()]);
    $blocker = app(App\Blockers\RaisedBlockers::class)->raise($hire, BlockerType::PossibleDuplicateInvoice, 'item.external_ref', App\Actions\Duplicates\CheckDuplicateInvoice::MESSAGES['draft'], ['ref' => 'H1699', 'number' => 7, 'date' => '2026-12-12']);
    app(BlockerEngine::class)->evaluate([$hire->id]);
    expect($hire->refresh()->status)->toBe(ItemStatus::Blocked);

    app(OverrideBlocker::class)->handle(superAdmin(), $blocker, 'Draft 7 was a test, deleted.');

    expect($blocker->refresh()->resolution)->toBe(BlockerResolution::Overridden)
        ->and($hire->refresh()->status)->toBe(ItemStatus::Queued);
});

it('refuses "Check again" once the hire has a draft', function (): void {
    Queue::fake([CheckDuplicateInvoiceJob::class]);
    $hire = hireInWindow(['status' => ItemStatus::DraftCreated]);

    expect(fn () => app(RequestDuplicateCheck::class)->handle(superAdmin(), $hire))->toThrow(ValidationException::class);
    Queue::assertNotPushed(CheckDuplicateInvoiceJob::class);
});

it('prunes the index once every source\'s window has passed', function (): void {
    fakeEconomicInvoices(booked: [501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['x'])]);
    runIndex($this->agreement);

    CarbonImmutable::setTestNow('2027-01-01 10:00:00');
    $this->artisan('duplicates:check')->assertSuccessful();

    expect(EconomicInvoiceText::query()->count())->toBe(0)
        ->and(app(EconomicInvoiceIndex::class)->state($this->agreement)['finished_at'])->toBeNull();
});

it('shows the index run on the Imports screen', function (): void {
    app(EconomicInvoiceIndex::class)->saveState($this->agreement, ['running' => true, 'started_at' => now()->toIso8601ZuluString(), 'finished_at' => null, 'total' => 40, 'fetched' => 12, 'pending' => [], 'last_count' => null, 'last_seconds' => null]);

    Livewire\Livewire::actingAs(superAdmin())->test(App\Livewire\Pages\Imports::class)
        ->assertSee(__('Fetching e-conomic invoices: :fetched of :total.', ['fetched' => 12, 'total' => 40]));
});

it('still checks a covered hire that arrives after the window\'s date, then lets the index go', function (): void {
    CarbonImmutable::setTestNow('2027-01-01 10:00:00');
    fakeEconomicInvoices();
    $hire = hireInWindow(['service_started_at' => '2026-12-31 20:00:00']);

    $this->artisan('duplicates:check')->assertSuccessful();

    expect($hire->refresh()->duplicate_checked_at)->not->toBeNull()
        ->and($hire->status)->toBe(ItemStatus::Queued)
        ->and(app(EconomicInvoiceIndex::class)->windowStart())->toBeNull();
});

it('takes a queued hire back to waiting when a window covers it later', function (): void {
    Queue::fake([CheckDuplicateInvoiceJob::class, IndexEconomicInvoicesJob::class]);
    $this->source->forceFill(['duplicate_check_until' => null])->save();
    $hire = hireInWindow();
    app(BlockerEngine::class)->evaluate([$hire->id]);
    expect($hire->refresh()->status)->toBe(ItemStatus::Queued);

    $this->source->forceFill(['duplicate_check_until' => '2026-12-31'])->save();
    app(BlockerEngine::class)->evaluate([$hire->id]);

    expect($hire->refresh()->status)->toBe(ItemStatus::Received);
});

it('searches a prefixed source\'s hires by their prefixed reference', function (): void {
    $this->source->forceFill(['reference_prefix' => 'SRC2'])->save();
    fakeEconomicInvoices(booked: [
        501 => economicInvoice(EconomicInvoiceKind::Booked, 501, ['Transfer H1699']),
        502 => economicInvoice(EconomicInvoiceKind::Booked, 502, ['Transfer SRC2-H1699']),
    ]);
    $hire = hireInWindow(['booking_ref' => null]);

    runIndex($this->agreement);
    new CheckDuplicateInvoiceJob($hire->id)->handle(app(App\Actions\Duplicates\CheckDuplicateInvoice::class));

    expect(ItemBlocker::query()->where('billable_item_id', $hire->id)->sole()->context['matches'])->toHaveCount(1)
        ->and(ItemBlocker::query()->where('billable_item_id', $hire->id)->sole()->context['matches'][0])->toMatchArray(['number' => 502, 'matched_ref' => 'SRC2-H1699']);
});
