<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/**
 * A user holding $role, with two-factor already on so admin roles aren't sent to
 * the two-factor setup. Seeds the roles first (the seeder is idempotent).
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(App\Enums\Role|string $role, array $attributes = [], bool $twoFactor = true): App\Models\User
{
    (new Database\Seeders\RolesAndPermissionsSeeder)->run();

    $factory = App\Models\User::factory()->withRole($role);

    return ($twoFactor ? $factory->withTwoFactor() : $factory)->create($attributes);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function superAdmin(array $attributes = []): App\Models\User
{
    return userWithRole(App\Enums\Role::SuperAdmin, $attributes);
}

/**
 * Marks the password as just confirmed, as the step-up modal does (ConfirmsPassword).
 */
function confirmPasswordInSession(): void
{
    session()->put(App\Actions\Account\ConfirmPassword::SESSION_KEY, time());
}

/**
 * A raw e-conomic response from tests/Fixtures/economic (real responses from the test company).
 */
function economicFixture(string $name): string
{
    return (string) file_get_contents(__DIR__.'/Fixtures/economic/'.$name.'.json');
}

/**
 * @return array<array-key, mixed>
 */
function economicJson(string $name): array
{
    /** @var array<array-key, mixed> */
    return json_decode(economicFixture($name), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A fake e-conomic response with the fixture's body.
 */
function economicResponse(string $fixture, int $status = 200): GuzzleHttp\Promise\PromiseInterface
{
    return Illuminate\Support\Facades\Http::response(economicFixture($fixture), $status, ['Content-Type' => 'application/json']);
}

/**
 * The CDS sample records (tests/Fixtures/cds/records.json) as raw = {client, hire,
 * report_row}, keyed by hire ref, without the fixture's "_case" notes.
 *
 * @return array<string, array<string, mixed>>
 */
function cdsRecords(): array
{
    /** @var array{records: list<array<string, mixed>>} $fixture */
    $fixture = json_decode((string) file_get_contents(__DIR__.'/Fixtures/cds/records.json'), true, flags: JSON_THROW_ON_ERROR);
    $records = [];

    foreach ($fixture['records'] as $record) {
        unset($record['_case']);
        /** @var array{hire: array{hire_ref: string}} $record */
        $records[$record['hire']['hire_ref']] = $record;
    }

    return $records;
}

/**
 * One CDS sample record, with changes merged in per part: ['hire' => ['hire_status' => …]].
 *
 * @param  array<string, array<string, mixed>>  $overrides
 * @return array<string, mixed>
 */
function cdsRaw(string $ref = 'H1699', array $overrides = []): array
{
    $raw = cdsRecords()[$ref];

    foreach ($overrides as $part => $values) {
        /** @var array<string, mixed> $section */
        $section = $raw[$part];
        $raw[$part] = array_replace($section, $values);
    }

    return $raw;
}

/**
 * The CDS source as seeded, with a cut-over that admits every sample record.
 *
 * @param  array<string, mixed>  $attributes
 */
function cdsSource(array $attributes = []): App\Models\Source
{
    return App\Models\Source::factory()->create([
        'key' => 'cds',
        'name' => 'CDS',
        'transformer' => App\Ingestion\Transformers\CdsTransformer::class,
        'cut_over_date' => '2026-11-01',
        ...$attributes,
    ]);
}

/**
 * A CDS sample record whose report-row money fields are written as another source (or an
 * agent passing the JSON on) might write the same numbers: see the "number formats" dataset.
 *
 * @param  Closure(int|float|string): (int|float|string)  $format
 * @return array<string, mixed>
 */
function cdsRawWithMoneyAs(string $ref, Closure $format): array
{
    /** @var array<string, mixed> $row */
    $row = cdsRaw($ref)['report_row'];
    $money = array_filter(
        array_intersect_key($row, array_flip(['fullRevenueIncTax', 'fullRevenue', 'fullCost'])),
        static fn (mixed $value): bool => $value !== null,
    );

    return cdsRaw($ref, ['report_row' => array_map($format, $money)]);
}

/**
 * A money value as a string with three decimals: a form none of the "number formats"
 * dataset uses, so a record sent first this way differs byte for byte from each of them.
 */
function threeDecimals(int|float|string $value): string
{
    return sprintf('%.3F', (float) $value);
}

/**
 * The CDS source with the country reference data production has: its cities, the Danish
 * postcodes from database/data and the seeded place aliases.
 */
function geoReferenceData(): App\Models\Source
{
    $source = App\Models\Source::query()->where('key', 'cds')->first() ?? cdsSource();

    if (App\Models\DanishPostcode::query()->exists()) {
        return $source;
    }

    (new Database\Seeders\CityCountrySeeder)->run();
    (new Database\Seeders\DanishPostcodeSeeder)->run();
    (new Database\Seeders\PlaceAliasSeeder)->run();

    return $source;
}

/**
 * Everything a hire needs to pass rules 1, 2 and 6: a connected agreement with EUR and DKK
 * enabled, complete invoicing defaults and the CDS source (cut-over 2026-11-01).
 */
function blockerWorld(): App\Models\Source
{
    $source = App\Models\Source::query()->where('key', 'cds')->first() ?? cdsSource();

    if (! App\Models\EconomicAgreement::query()->exists()) {
        App\Models\EconomicAgreement::factory()->create(['currencies' => ['DKK', 'EUR'], 'currencies_refreshed_at' => now()]);
    }

    app(App\Settings\InvoicingSettings::class)->fill([
        'default_layout_number' => 21,
        'default_payment_terms_number' => 1,
        'default_vat_zone_number' => 2,
    ])->save();

    return $source;
}

/**
 * A hire that passes every rule: resolved, priced, after the cut-over, its client linked.
 *
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $clientAttributes
 */
function readyHire(array $attributes = [], array $clientAttributes = [], bool $linked = true): App\Models\BillableItem
{
    $source = blockerWorld();
    $client = $attributes['source_client_id'] ?? null;

    if ($client === null) {
        $client = App\Models\SourceClient::factory()->create(['source_id' => $source->id, ...$clientAttributes])->id;

        if ($linked) {
            App\Models\CustomerMapping::factory()->create([
                'source_client_id' => $client,
                'economic_agreement_id' => App\Models\EconomicAgreement::query()->value('id'),
            ]);
        }
    }

    return App\Models\BillableItem::factory()->forSource($source)->resolved()->create([
        'service_started_at' => '2026-12-01 09:00:00',
        ...$attributes,
        'source_client_id' => $client,
    ]);
}

/**
 * An e-conomic customer as GET /customers returns it, from the test company's sample.
 *
 * @return array<string, mixed>
 */
function economicCustomer(int $number, string $name = 'Flux Tours', ?string $email = null, bool $barred = false): array
{
    return [...economicJson('customer-created'), 'customerNumber' => $number, 'name' => $name, 'email' => $email, 'barred' => $barred];
}

/**
 * A draft as e-conomic returns it, from the test company's sample.
 *
 * @return array<string, mixed>
 */
function economicDraft(int $number = 1, string $ref = 'H1699', int $customer = 112, string $net = '135.00', string $vat = '0.00'): array
{
    return [
        ...economicJson('draft-created'),
        'draftInvoiceNumber' => $number,
        'customer' => ['customerNumber' => $customer],
        'references' => ['other' => $ref],
        'netAmount' => (float) $net,
        'vatAmount' => (float) $vat,
        'grossAmount' => (float) $net + (float) $vat,
    ];
}

/**
 * Fakes e-conomic by endpoint. Each value is a list of responses served in turn (the last one
 * repeats): an array is sent as JSON with 200 (201 for the POST), a Closure is called (to throw
 * a connection error), anything else is returned as is.
 *
 * Booked invoices by reference answer "none" unless given.
 *
 * @param  array{customer?: list<mixed>, byReference?: list<mixed>, draft?: list<mixed>, booked?: list<mixed>, post?: list<mixed>, put?: list<mixed>}  $routes
 */
function fakeEconomicDrafts(array $routes): void
{
    $served = [];

    Illuminate\Support\Facades\Http::fake(function (Illuminate\Http\Client\Request $request) use ($routes, &$served) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $route = match (true) {
            $request->method() === 'GET' && str_starts_with($path, '/customers/') => 'customer',
            $request->method() === 'GET' && $path === '/invoices/drafts' => 'byReference',
            $request->method() === 'GET' && $path === '/invoices/booked' => 'booked',
            $request->method() === 'GET' && preg_match('#^/invoices/drafts/\d+$#', $path) === 1 => 'draft',
            $request->method() === 'POST' && $path === '/invoices/drafts' => 'post',
            $request->method() === 'PUT' && str_starts_with($path, '/invoices/drafts/') => 'put',
            default => throw new RuntimeException('Unexpected e-conomic call: '.$request->method().' '.$path),
        };

        /** @var list<mixed> $responses */
        $responses = $routes[$route] ?? ($route === 'booked' ? [noDrafts()] : throw new RuntimeException('No fake for '.$route));
        $index = min($served[$route] ?? 0, count($responses) - 1);
        $served[$route] = ($served[$route] ?? 0) + 1;
        $response = $responses[$index];

        return match (true) {
            $response instanceof Closure => $response(),
            is_array($response) => Illuminate\Support\Facades\Http::response($response, $route === 'post' ? 201 : 200),
            default => $response,
        };
    });
}

/**
 * @return array<string, mixed>
 */
function noDrafts(): array
{
    return economicJson('drafts-empty');
}

/**
 * @param  array<string, mixed>  $draft
 * @return array<string, mixed>
 */
function draftsFound(array $draft): array
{
    return ['collection' => [$draft], 'pagination' => ['results' => 1]];
}

/** POST /invoices/drafts calls in api_logs. */
function postCount(): int
{
    return App\Models\ApiLog::query()->where('method', 'POST')->where('endpoint', '/invoices/drafts')->count();
}

/**
 * A hire that passed every rule and is queued, its client linked to customer $customer.
 *
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $clientAttributes
 * @param  (Closure(App\Models\BillableItem): mixed)|null  $before  runs before the rules, e.g. to record a decision
 */
function queuedHire(array $attributes = [], array $clientAttributes = [], int $customer = 112, ?Closure $before = null): App\Models\BillableItem
{
    $item = readyHire(['external_ref' => 'H1699', 'amount_minor' => 13_500, ...$attributes], $clientAttributes);
    App\Models\CustomerMapping::query()->where('source_client_id', $item->source_client_id)->update(['economic_customer_number' => $customer, 'economic_customer_name' => 'Flux Tours']);

    if ($before instanceof Closure) {
        $before($item);
    }

    app(App\Blockers\BlockerEngine::class)->evaluate([$item->id]);

    $item->refresh();
    expect($item->status)->toBe(App\Enums\ItemStatus::Queued);

    return $item;
}
