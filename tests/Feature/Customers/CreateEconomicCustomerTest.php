<?php

declare(strict_types=1);

use App\Actions\Customers\CreateEconomicCustomer;
use App\Enums\AuditEvent;
use App\Enums\MatchMethod;
use App\Enums\Role;
use App\Models\CustomerMapping;
use App\Models\SourceClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->source = blockerWorld();
    $this->client = SourceClient::factory()->create(['source_id' => $this->source->id, 'name' => 'Nordlys Events', 'email' => 'billing@nordlys.example']);
    Http::fake(['restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones')]);
});

/**
 * @param  array<string, mixed>  $input
 */
function createCustomer(SourceClient $client, array $input = [], ?App\Models\User $actor = null): CustomerMapping
{
    return app(CreateEconomicCustomer::class)->handle($actor ?? superAdmin(), $client, [
        'name' => 'Nordlys Events',
        'email' => 'billing@nordlys.example',
        'vat_zone_number' => 2,
        'number_mode' => CreateEconomicCustomer::NUMBER_ASSIGN,
        'customer_number' => null,
        ...$input,
    ]);
}

it('lets e-conomic assign the number (customerNumber omitted), links it as admin_created and audits it', function (): void {
    Http::fake(['restapi.e-conomic.com/customers' => Http::response(economicCustomer(112, 'Nordlys Events', 'billing@nordlys.example'), 201)]);

    $mapping = createCustomer($this->client);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && ! array_key_exists('customerNumber', $request->data())
        && $request['currency'] === $this->source->default_currency
        && $request['vatZone'] === ['vatZoneNumber' => 2]
        && $request['paymentTerms'] === ['paymentTermsNumber' => 1]
        && $request['customerGroup'] === ['customerGroupNumber' => 1]
        && $request['layout'] === ['layoutNumber' => 21]);
    expect($mapping)->economic_customer_number->toBe(112)->match_method->toBe(MatchMethod::AdminCreated)
        ->and(Activity::query()->where('event', AuditEvent::CustomerCreated->value)->sole()->properties->get('customer_number'))->toBe(112);
});

it('creates the typed number once it is checked free', function (): void {
    Http::fake([
        'restapi.e-conomic.com/customers/5000' => economicResponse('customer-not-found', 404),
        'restapi.e-conomic.com/customers' => Http::response(economicCustomer(5000, 'Nordlys Events'), 201),
    ]);

    $mapping = createCustomer($this->client, ['number_mode' => CreateEconomicCustomer::NUMBER_TYPED, 'customer_number' => '5000']);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST' && $request['customerNumber'] === 5000);
    expect($mapping->economic_customer_number)->toBe(5000);
});

it('refuses a typed number that is taken, before posting anything', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/111' => Http::response(economicCustomer(111, 'Adhoc Clients'))]);

    expect(fn (): CustomerMapping => createCustomer($this->client, ['number_mode' => CreateEconomicCustomer::NUMBER_TYPED, 'customer_number' => '111']))
        ->toThrow(ValidationException::class, 'Customer 111 already exists in e-conomic.');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

it('shows e-conomic\'s message for a 400, and links nothing', function (): void {
    Http::fake(['restapi.e-conomic.com/customers' => economicResponse('error-validation', 400)]);

    try {
        createCustomer($this->client);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('customer')
            ->and($exception->errors()['customer'][0])->toStartWith('e-conomic refused the customer:');
    }

    expect(CustomerMapping::query()->exists())->toBeFalse();
});

it('never sends the POST again after a 5xx or a timeout', function (Closure $answer): void {
    $posts = 0;
    Http::fake(['restapi.e-conomic.com/customers' => function () use (&$posts, $answer) {
        $posts++;

        return $answer();
    }]);

    expect(fn (): CustomerMapping => createCustomer($this->client))->toThrow(ValidationException::class, 'Check in e-conomic whether it was created')
        ->and($posts)->toBe(1);
})->with([
    // A Closure-typed dataset value is passed through as is: each one is the answer itself.
    '503' => [fn () => Http::response(['message' => 'Service unavailable'], 503)],
    'timeout' => [fn (): never => throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received')],
]);

it('offers the VAT zones from e-conomic and defaults to the settings\' VAT zone', function (): void {
    Livewire\Livewire::actingAs(superAdmin())->test(App\Livewire\Clients\CustomerLinker::class)
        ->call('openCreate', $this->client->id)
        ->assertSet('showCreate', true)
        ->assertSet('vatZone', '2')
        ->assertSet('name', 'Nordlys Events')
        ->assertSee('3 · Abroad');
});

it('validates the VAT zone against e-conomic\'s list', function (): void {
    expect(fn (): CustomerMapping => createCustomer($this->client, ['vat_zone_number' => 99]))->toThrow(ValidationException::class);
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

it('needs the create permission', function (): void {
    expect(fn (): CustomerMapping => createCustomer($this->client, actor: userWithRole(Role::Viewer)))->toThrow(AuthorizationException::class);
});

it('shows a failed number check as a message, and posts nothing', function (): void {
    Http::fake(['restapi.e-conomic.com/customers/5000' => Http::response(['message' => 'Service unavailable'], 503)]);

    expect(fn (): CustomerMapping => createCustomer($this->client, ['number_mode' => CreateEconomicCustomer::NUMBER_TYPED, 'customer_number' => '5000']))
        ->toThrow(ValidationException::class, 'e-conomic could not be asked');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

it('creates one customer per client at a time, and none for a client linked meanwhile', function (): void {
    $lock = Illuminate\Support\Facades\Cache::lock('create-customer:'.$this->client->id, 120);
    $lock->get();

    expect(fn (): CustomerMapping => createCustomer($this->client))->toThrow(ValidationException::class, 'already being created');
    $lock->release();

    CustomerMapping::factory()->create(['source_client_id' => $this->client->id, 'economic_agreement_id' => App\Models\EconomicAgreement::current()?->id]);

    expect(fn (): CustomerMapping => createCustomer($this->client))->toThrow(ValidationException::class, 'linked meanwhile');
    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
});

it('names the created customer when linking it fails afterwards', function (): void {
    Http::fake([
        'restapi.e-conomic.com/customers' => Http::response([...economicCustomer(112, 'Nordlys Events'), 'barred' => true], 201),
    ]);

    expect(fn (): CustomerMapping => createCustomer($this->client))->toThrow(ValidationException::class, 'Customer 112 was created in e-conomic but could not be linked.');
});
