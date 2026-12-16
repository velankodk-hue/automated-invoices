<?php

declare(strict_types=1);

use App\Actions\Customers\FindCustomerCandidates;
use App\Enums\BlockerType;
use App\Enums\MatchMethod;
use App\Jobs\FindCustomerCandidatesJob;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\ItemBlocker;
use App\Models\SourceClient;
use App\Settings\InvoicingSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->source = blockerWorld();
    $this->client = SourceClient::factory()->create(['source_id' => $this->source->id, 'name' => 'Flux Tours', 'email' => ' Bookings@Flux-Tours.example ']);
});

/**
 * e-conomic answering the email search with $byEmail and the name search with $byName.
 *
 * @param  list<array<string, mixed>>  $byEmail
 * @param  list<array<string, mixed>>  $byName
 */
function fakeCustomerSearch(array $byEmail, array $byName): void
{
    Http::fake(function (Request $request) use ($byEmail, $byName) {
        $filter = (string) ($request->data()['filter'] ?? '');

        return match (true) {
            str_starts_with($filter, 'email$eq:') => Http::response(['collection' => $byEmail]),
            str_starts_with($filter, 'name$like:') => Http::response(['collection' => $byName]),
            preg_match('#/customers/(\d+)$#', $request->url(), $number) === 1 => Http::response(economicCustomer((int) $number[1])),
            default => Http::response(['message' => 'unexpected'], 500),
        };
    });
}

function findCandidates(SourceClient $client): ?CustomerMapping
{
    return app(FindCustomerCandidates::class)->handle($client);
}

it('links the one customer with the exact name and email automatically (auto_exact)', function (): void {
    fakeCustomerSearch([economicCustomer(112, 'FLUX TOURS ', 'bookings@flux-tours.example')], [economicCustomer(112, 'FLUX TOURS ', 'bookings@flux-tours.example'), economicCustomer(140, 'Flux Tours Nordic', 'nordic@flux.example')]);

    $mapping = findCandidates($this->client);

    expect($mapping)
        ->economic_customer_number->toBe(112)
        ->match_method->toBe(MatchMethod::AutoExact)
        ->linked_by->toBeNull()
        ->and($this->client->refresh()->candidates_checked_at)->not->toBeNull();
});

it('does not link automatically when the setting is off, and stores the candidates instead', function (): void {
    $settings = app(InvoicingSettings::class);
    $settings->auto_link_customers = false;
    $settings->save();
    fakeCustomerSearch([economicCustomer(112, 'Flux Tours', 'bookings@flux-tours.example')], []);

    expect(findCandidates($this->client))->toBeNull()
        ->and(CustomerMapping::query()->exists())->toBeFalse()
        ->and($this->client->refresh()->candidates()[0])->number->toBe(112)->exact->toBeTrue()->matchedOn->toBe(['email']);
});

it('does not link automatically when two customers match exactly', function (): void {
    fakeCustomerSearch([economicCustomer(112, 'Flux Tours', 'bookings@flux-tours.example'), economicCustomer(150, 'Flux Tours', 'bookings@flux-tours.example')], []);

    expect(findCandidates($this->client))->toBeNull()
        ->and(array_map(fn ($candidate): int => $candidate->number, $this->client->refresh()->candidates()))->toBe([112, 150]);
});

it('never links a barred customer, and marks it in the candidates', function (): void {
    fakeCustomerSearch([economicCustomer(112, 'Flux Tours', 'bookings@flux-tours.example', barred: true)], []);

    expect(findCandidates($this->client))->toBeNull()
        ->and($this->client->refresh()->candidates()[0])->barred->toBeTrue()->exact->toBeTrue();
});

it('keeps at most 5 candidates, exact first, then email matches, and shows them in rule 7', function (): void {
    fakeCustomerSearch(
        [economicCustomer(300, 'Other name', 'bookings@flux-tours.example')],
        array_map(fn (int $number): array => economicCustomer($number, 'Flux Tours '.$number, 'x'.$number.'@example.test'), [201, 202, 203, 204, 205]),
    );
    $hire = readyHire(['source_client_id' => $this->client->id]);

    findCandidates($this->client);

    expect(array_map(fn ($candidate): int => $candidate->number, $this->client->refresh()->candidates()))->toBe([300, 201, 202, 203, 204])
        ->and(ItemBlocker::query()->where('billable_item_id', $hire->id)->where('type', BlockerType::CustomerNotLinked)->sole()->context['candidates'][0])
        ->toMatchArray(['number' => 300, 'matched_on' => ['email'], 'exact' => false]);
});

it('skips a client that is linked, excluded or ad hoc, without asking e-conomic', function (array $attributes, bool $linked): void {
    $this->client->forceFill($attributes)->save();
    if ($linked) {
        CustomerMapping::factory()->create(['source_client_id' => $this->client->id, 'economic_agreement_id' => EconomicAgreement::query()->value('id')]);
    }

    expect(findCandidates($this->client))->toBeNull();
    Http::assertNothingSent();
})->with([
    'linked' => [[], true],
    'excluded' => [['is_excluded' => true], false],
    'ad hoc' => [['is_adhoc' => true], false],
]);

it('is queued once per client while one is waiting, on the economic queue', function (): void {
    Queue::fake();

    dispatch(new FindCustomerCandidatesJob($this->client->id));
    dispatch(new FindCustomerCandidatesJob($this->client->id));

    Queue::assertPushedOn('economic', FindCustomerCandidatesJob::class);
    Queue::assertPushed(FindCustomerCandidatesJob::class, 1);
});

it('queues a lookup for the unlinked clients an import brings, and the import never waits for e-conomic', function (): void {
    Queue::fake([FindCustomerCandidatesJob::class]);
    geoReferenceData();

    app(App\Ingestion\IngestPipeline::class)->receive($this->source, App\Models\User::factory()->create(), new App\Ingestion\Data\RunData((string) Str::uuid(), 1, 1), [
        ['external_ref' => 'H1699', 'raw' => cdsRaw('H1699')],
    ]);

    $client = SourceClient::query()->where('external_code', cdsRaw('H1699')['client']['client_code'])->sole();
    Queue::assertPushed(FindCustomerCandidatesJob::class, fn (FindCustomerCandidatesJob $job): bool => $job->sourceClientId === $client->id);
    expect(App\Models\BillableItem::query()->where('external_ref', 'H1699')->exists())->toBeTrue();
    Http::assertNothingSent();
});
