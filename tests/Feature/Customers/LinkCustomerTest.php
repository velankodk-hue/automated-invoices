<?php

declare(strict_types=1);

use App\Actions\Clients\UpdateSourceClientFlags;
use App\Actions\Customers\LinkCustomer;
use App\Actions\Customers\UnlinkCustomer;
use App\Blockers\RaisedBlockers;
use App\Enums\AuditEvent;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Enums\MatchMethod;
use App\Enums\Role;
use App\Events\InvoicingSettingsUpdated;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\ItemBlocker;
use App\Models\SourceClient;
use App\Settings\InvoicingSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->source = blockerWorld();
    $this->agreement = EconomicAgreement::query()->sole();
});

function linkClient(SourceClient $client, int $number, MatchMethod $method = MatchMethod::AdminSelected, ?App\Models\User $actor = null): CustomerMapping
{
    return app(LinkCustomer::class)->handle($actor ?? superAdmin(), $client, $number, $method);
}

it('links a client to a customer that exists and is not barred, storing its name and auditing it', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/112' => Http::response(economicCustomer(112))]);
    $admin = superAdmin();
    $client = SourceClient::factory()->create(['source_id' => $this->source->id]);

    $mapping = linkClient($client, 112, actor: $admin);

    expect($mapping)
        ->economic_customer_number->toBe(112)
        ->economic_customer_name->toBe('Flux Tours')
        ->match_method->toBe(MatchMethod::AdminSelected)
        ->linked_by->toBe($admin->id)
        ->economic_agreement_id->toBe($this->agreement->id);

    $audit = Activity::query()->where('event', AuditEvent::CustomerLinked->value)->sole();
    expect($audit->subject_id)->toBe($client->id)
        ->and($audit->properties->all())->toMatchArray(['customer_number' => 112, 'customer_name' => 'Flux Tours', 'match_method' => 'admin_selected']);
});

it('refuses a customer that is missing or barred, and links nothing', function (array $response, int $status, string $message): void {
    Http::fake(['restapi.e-conomic.com/customers/*' => Http::response($response, $status)]);
    $client = SourceClient::factory()->create(['source_id' => $this->source->id]);

    expect(fn (): CustomerMapping => linkClient($client, 112))->toThrow(ValidationException::class, $message)
        ->and(CustomerMapping::query()->count())->toBe(0);
})->with([
    'missing' => [fn (): array => economicJson('customer-not-found'), 404, 'Customer 112 does not exist in e-conomic.'],
    'barred' => [fn (): array => economicCustomer(112, barred: true), 200, 'Customer 112 is barred in e-conomic.'],
]);

it('needs the linking permission', function (): void {
    $client = SourceClient::factory()->create(['source_id' => $this->source->id]);

    expect(fn (): CustomerMapping => linkClient($client, 112, actor: userWithRole(Role::Viewer)))->toThrow(AuthorizationException::class);
    Http::assertNothingSent();
});

it('checks every open hire of the client again, which reach 0 blockers', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/112' => Http::response(economicCustomer(112))]);
    $first = readyHire(linked: false);
    $second = readyHire(['source_client_id' => $first->source_client_id, 'external_ref' => 'H2000']);
    app(App\Blockers\BlockerEngine::class)->evaluate([$first->id, $second->id]);
    expect($first->refresh()->status)->toBe(ItemStatus::Blocked);

    linkClient($first->sourceClient, 112);

    expect($first->refresh()->status)->toBe(ItemStatus::Queued)
        ->and($second->refresh()->status)->toBe(ItemStatus::Queued);
});

it('lets several clients share one customer', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/112' => Http::response(economicCustomer(112))]);
    [$one, $two] = SourceClient::factory()->count(2)->create(['source_id' => $this->source->id])->all();

    linkClient($one, 112);
    linkClient($two, 112);

    expect(CustomerMapping::query()->whereNull('invalidated_at')->where('economic_customer_number', 112)->count())->toBe(2);
});

it('relinks: the old mapping is invalidated and kept, and the audit names the previous customer', function (): void {
    Http::fake([
        'restapi.e-conomic.com/customers/112' => Http::response(economicCustomer(112)),
        'restapi.e-conomic.com/customers/113' => Http::response(economicCustomer(113, 'Flux Tours GmbH')),
    ]);
    $client = SourceClient::factory()->create(['source_id' => $this->source->id]);
    $old = linkClient($client, 112);

    $new = linkClient($client, 113);

    expect($old->refresh()->invalidated_at)->not->toBeNull()
        ->and($old->invalidated_reason)->toBe('Relinked to customer 113')
        ->and($client->activeMapping()->sole()->is($new))->toBeTrue()
        ->and(Activity::query()->where('event', AuditEvent::CustomerLinked->value)->latest('id')->first()?->properties->get('previous_customer_number'))->toBe(112);
});

it('clears rule 11 (customer invalid in e-conomic) on the client\'s hires', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/113' => Http::response(economicCustomer(113))]);
    $hire = readyHire();
    $blocker = app(RaisedBlockers::class)->raise($hire, BlockerType::CustomerInvalidInEconomic, 'client.code', 'Customer :number is barred in e-conomic.', ['number' => 112]);

    linkClient($hire->sourceClient, 113);

    expect($blocker->refresh())
        ->resolved_at->not->toBeNull()
        ->resolution->toBe(BlockerResolution::Fixed)
        ->and($hire->refresh()->status)->toBe(ItemStatus::Queued);
});

it('unlinks with a reason, keeping the mapping, and blocks the client\'s hires again', function (): void {
    $hire = readyHire();
    app(App\Blockers\BlockerEngine::class)->evaluate([$hire->id]);
    expect($hire->refresh()->status)->toBe(ItemStatus::Queued);

    $mapping = app(UnlinkCustomer::class)->handle(superAdmin(), $hire->sourceClient, 'Wrong customer');

    expect($mapping?->refresh()->invalidated_reason)->toBe('Wrong customer')
        ->and(CustomerMapping::query()->count())->toBe(1)
        ->and($hire->refresh()->status)->toBe(ItemStatus::Blocked)
        ->and(ItemBlocker::query()->where('billable_item_id', $hire->id)->whereNull('resolved_at')->sole()->type)->toBe(BlockerType::CustomerNotLinked)
        ->and(fn () => app(UnlinkCustomer::class)->handle(superAdmin(), $hire->sourceClient, ' '))->toThrow(ValidationException::class);
});

describe('ad hoc clients', function (): void {
    beforeEach(function (): void {
        Http::fake([
            'restapi.e-conomic.com/customers/111' => Http::response(economicCustomer(111, 'Adhoc Clients')),
            'restapi.e-conomic.com/customers/222' => Http::response(economicCustomer(222, 'Walk-in')),
        ]);
    });

    it('links a client to the ad hoc customer when it is flagged ad hoc, and removes that link when unflagged', function (): void {
        Illuminate\Support\Facades\Queue::fake([App\Jobs\FindCustomerCandidatesJob::class]);
        $client = SourceClient::factory()->create(['source_id' => $this->source->id]);

        app(UpdateSourceClientFlags::class)->handle(superAdmin(), $client, ['is_adhoc' => true]);
        $mapping = $client->activeMapping()->sole();
        expect($mapping)->economic_customer_number->toBe(111)->match_method->toBe(MatchMethod::AdhocDefault)->linked_by->toBeNull();

        app(UpdateSourceClientFlags::class)->handle(superAdmin(), $client, ['is_adhoc' => false]);
        expect($mapping->refresh()->invalidated_at)->not->toBeNull()
            ->and($client->activeMapping()->exists())->toBeFalse();
        // Now an ordinary client: it gets its own lookup.
        Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\FindCustomerCandidatesJob::class, fn (App\Jobs\FindCustomerCandidatesJob $job): bool => $job->sourceClientId === $client->id);
    });

    it('links an ad hoc client the first time an import brings it', function (): void {
        geoReferenceData();
        $raw = cdsRaw('H1699', ['client' => ['client_code' => 'ADHOC'], 'hire' => ['client_code' => 'ADHOC']]);

        app(App\Ingestion\IngestPipeline::class)->receive($this->source, App\Models\User::factory()->create(), new App\Ingestion\Data\RunData((string) Str::uuid(), 1, 1), [
            ['external_ref' => 'H1699', 'raw' => $raw],
        ]);

        $client = SourceClient::query()->sole();
        expect($client->is_adhoc)->toBeTrue()
            ->and($client->activeMapping()->sole())->economic_customer_number->toBe(111)->match_method->toBe(MatchMethod::AdhocDefault);
    });

    it('follows the ad hoc customer setting, but leaves a link a person chose', function (): void {
        $automatic = SourceClient::factory()->adhoc()->create(['source_id' => $this->source->id]);
        $chosen = SourceClient::factory()->create(['source_id' => $this->source->id, 'is_adhoc' => true, 'external_code' => 'WALKIN']);
        app(App\Actions\Customers\EnsureAdhocMapping::class)->handle($automatic);
        linkClient($chosen, 111);

        $settings = app(InvoicingSettings::class);
        $settings->adhoc_customer_number = 222;
        $settings->save();
        InvoicingSettingsUpdated::dispatch();

        expect($automatic->activeMapping()->sole())->economic_customer_number->toBe(222)->match_method->toBe(MatchMethod::AdhocDefault)
            ->and($chosen->activeMapping()->sole())->economic_customer_number->toBe(111)->match_method->toBe(MatchMethod::AdminSelected);
    });

    it('links ad hoc clients again on a new agreement and leaves the others unlinked there, keeping the old mappings', function (): void {
        $adhoc = SourceClient::factory()->adhoc()->create(['source_id' => $this->source->id]);
        $regular = SourceClient::factory()->create(['source_id' => $this->source->id]);
        app(App\Actions\Customers\EnsureAdhocMapping::class)->handle($adhoc);
        CustomerMapping::factory()->create(['source_client_id' => $regular->id, 'economic_agreement_id' => $this->agreement->id]);

        $this->agreement->forceFill(['grant_token' => null, 'status' => App\Enums\AgreementStatus::Revoked])->save();
        $production = EconomicAgreement::factory()->create(['agreement_number' => 7654321, 'verified_at' => now()->addMinute()]);
        App\Events\EconomicConnectionChanged::dispatch('agreement_switched');

        expect(EconomicAgreement::current()?->is($production))->toBeTrue()
            ->and(CustomerMapping::query()->where('economic_agreement_id', $this->agreement->id)->whereNull('invalidated_at')->count())->toBe(2)
            ->and(CustomerMapping::query()->where('economic_agreement_id', $production->id)->sole())
            ->source_client_id->toBe($adhoc->id)
            ->match_method->toBe(MatchMethod::AdhocDefault);
    });
});

it('never lets an automatic link replace a link a person made meanwhile', function (MatchMethod $automatic, array $replaceable): void {
    Http::fake(['restapi.e-conomic.com/customers/*' => fn ($request) => Http::response(economicCustomer((int) basename($request->url())))]);
    $client = SourceClient::factory()->create(['source_id' => $this->source->id]);
    $chosen = linkClient($client, 500);

    $result = app(LinkCustomer::class)->handle(null, $client, 312, $automatic, replaceable: $replaceable);

    expect($result->id)->toBe($chosen->id)
        ->and($client->activeMapping()->sole())->economic_customer_number->toBe(500)->invalidated_at->toBeNull();
})->with([
    'lookup' => [MatchMethod::AutoExact, []],
    'ad hoc' => [MatchMethod::AdhocDefault, [MatchMethod::AdhocDefault]],
]);

it('shows only the current agreement\'s link', function (): void {
    $client = SourceClient::factory()->create(['source_id' => $this->source->id]);
    $old = EconomicAgreement::factory()->create(['agreement_number' => 999, 'grant_token' => null, 'status' => App\Enums\AgreementStatus::Revoked, 'verified_at' => now()->subYear()]);
    CustomerMapping::factory()->create(['source_client_id' => $client->id, 'economic_agreement_id' => $old->id, 'economic_customer_number' => 7]);

    expect($client->activeMapping)->toBeNull();
});
