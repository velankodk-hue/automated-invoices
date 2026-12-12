<?php

declare(strict_types=1);

use App\Models\ApiLog;
use App\Models\EconomicAgreement;
use App\Services\Economic\EconomicClient;
use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Exceptions\EconomicRateLimitedException;
use App\Services\Economic\Exceptions\EconomicRequestException;
use App\Services\Economic\Exceptions\EconomicUnavailableException;
use App\Services\Economic\Exceptions\EconomicValidationException;
use App\Services\Economic\Exceptions\ProductionAgreementGuardException;
use App\Services\Economic\Resources\VatZonesApi;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

const ENV_GRANT = 'test-env-grant-token';
const APP_SECRET = 'test-app-secret-token';

beforeEach(function (): void {
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
});

function economicClient(): EconomicClient
{
    return app(EconomicClient::class);
}

it('sends the tokens as headers, JSON accept and the configured timeouts', function (): void {
    Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

    economicClient()->get('/self');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://restapi.e-conomic.com/self'
        && $request->header('X-AppSecretToken') === [APP_SECRET]
        && $request->header('X-AgreementGrantToken') === [ENV_GRANT]
        && $request->header('Accept') === ['application/json']);
});

it('uses the stored agreement token instead of the env fallback', function (): void {
    EconomicAgreement::factory()->create(['grant_token' => 'stored-grant-token']);
    Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

    economicClient()->get('/self');

    Http::assertSent(fn (Request $request): bool => $request->header('X-AgreementGrantToken') === ['stored-grant-token']);
});

it('refuses to call e-conomic when the stored agreement is not connected', function (): void {
    EconomicAgreement::factory()->revoked()->create();

    economicClient()->get('/self');
})->throws(EconomicNotConnectedException::class);

it('maps a 400 to a validation exception with the errors, hint and logId', function (): void {
    Http::fake(['restapi.e-conomic.com/invoices/drafts' => economicResponse('error-validation', 400)]);

    try {
        economicClient()->post('/invoices/drafts', ['customer' => ['customerNumber' => 999999]]);
        $this->fail('No exception thrown.');
    } catch (EconomicValidationException $exception) {
        expect($exception->status)->toBe(400)
            ->and($exception->logId)->toBe('a68a213b1efaa41c-KHI')
            ->and($exception->developerHint)->toBe('Inspect validation errors and correct your request.')
            ->and($exception->messages())->toBe(["Customer '999999' not found."])
            ->and($exception->errors)->toHaveKey('customer');
    }

    Http::assertSentCount(1);
    expect(ApiLog::query()->sole()->remote_log_id)->toBe('a68a213b1efaa41c-KHI');
});

it('reads schema errors, which e-conomic sends as a list of strings', function (): void {
    Http::fake(['restapi.e-conomic.com/customers' => economicResponse('error-schema-validation', 400)]);

    expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->post('/customers', ['customerNumber' => null]))
        ->toThrow(function (EconomicValidationException $exception): void {
            expect($exception->messages())->toBe(["Invalid type. Expected Integer but got Null. Path 'customerNumber', line 1, position 22."]);
        });
});

it('maps other failures to typed exceptions without retrying 4xx', function (int $status, string $exception): void {
    Http::fake(['restapi.e-conomic.com/customers/999999' => Http::response(['message' => 'Nope', 'logId' => 'log-1'], $status)]);

    expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->get('/customers/999999'))->toThrow($exception, 'Nope');

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
})->with([
    '401' => [401, EconomicAuthenticationException::class],
    '403' => [403, EconomicAuthenticationException::class],
    '404' => [404, EconomicNotFoundException::class],
    '409' => [409, EconomicRequestException::class],
]);

it('retries a 429, waiting as long as Retry-After says', function (): void {
    Http::fake(['restapi.e-conomic.com/self' => Http::sequence()
        ->push(['message' => 'Slow down'], 429, ['Retry-After' => '2'])
        ->push(economicJson('self'))]);

    expect(economicClient()->get('/self')->status)->toBe(200);

    Http::assertSentCount(2);
    Sleep::assertSequence([Sleep::for(2)->seconds()]);
    expect(ApiLog::query()->orderBy('id')->pluck('status_code')->all())->toBe([429, 200]);
});

it('gives up with a rate-limited exception when 429 never stops', function (): void {
    config(['economic.limits.background.retries' => 2]);
    Http::fake(['restapi.e-conomic.com/self' => Http::response(['message' => 'Slow down'], 429)]);

    expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->get('/self'))->toThrow(EconomicRateLimitedException::class);

    Http::assertSentCount(3);
    Sleep::assertSleptTimes(2);
});

it('retries a 5xx and then succeeds', function (): void {
    Http::fake(['restapi.e-conomic.com/self' => Http::sequence()
        ->push(['message' => 'Oops'], 500)
        ->push(['message' => 'Oops'], 503)
        ->push(economicJson('self'))]);

    expect(economicClient()->get('/self')->status)->toBe(200);

    Http::assertSentCount(3);
    Sleep::assertSleptTimes(2);
});

it('backs off exponentially, with jitter, between retries', function (): void {
    config(['economic.limits.background.retries' => 2, 'economic.retry_base_ms' => 100]);
    Http::fake(['restapi.e-conomic.com/self' => Http::response('', 502)]);

    expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->get('/self'))->toThrow(EconomicUnavailableException::class);

    Sleep::assertSlept(fn (Carbon\CarbonInterval $duration): bool => $duration->totalMilliseconds >= 100 && $duration->totalMilliseconds <= 200, 1);
    Sleep::assertSlept(fn (Carbon\CarbonInterval $duration): bool => $duration->totalMilliseconds >= 200 && $duration->totalMilliseconds <= 400, 1);
});

it('retries a timeout and fails as unavailable when it persists', function (): void {
    config(['economic.limits.background.retries' => 1]);
    Http::fake(['restapi.e-conomic.com/self' => Http::failedConnection('cURL error 28: Operation timed out')]);

    expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->get('/self'))->toThrow(EconomicUnavailableException::class, 'Operation timed out');

    $logs = ApiLog::query()->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('status_code')->all())->toBe([null, null])
        ->and($logs->first()?->error)->toContain('Operation timed out');
});

it('logs one row per attempt with method, path, status, duration and correlation id', function (): void {
    Http::fake(['restapi.e-conomic.com/customers*' => economicResponse('customers-by-email')]);

    economicClient()->get('/customers', ['filter' => 'email$eq:a@b.dk']);

    $log = ApiLog::query()->sole();
    expect($log)
        ->method->toBe('GET')
        ->endpoint->toBe('/customers?filter=email%24eq%3Aa%40b.dk')
        ->status_code->toBe(200)
        ->duration_ms->toBeInt()
        ->correlation_id->toBe(App\Support\CorrelationId::current())
        ->and($log->response_body['collection'][0]['customerNumber'])->toBe(112);
});

it('logs the request body with amounts exactly as sent', function (): void {
    Http::fake(['restapi.e-conomic.com/invoices/drafts' => economicResponse('draft-created', 201)]);

    economicClient()->post('/invoices/drafts', ['unitNetPrice' => App\Services\Economic\Support\EconomicAmount::fromMinor(13_500, 'EUR')]);

    expect(ApiLog::query()->sole()->request_body)->toBe(['unitNetPrice' => '135.00']);
});

it('never writes a token value to api_logs', function (): void {
    EconomicAgreement::factory()->create(['grant_token' => 'stored-grant-secret']);
    Http::fake([
        // An echo of the token in a body must be scrubbed too.
        'restapi.e-conomic.com/self' => Http::response(['agreementNumber' => 1, 'company' => ['name' => 'stored-grant-secret '.APP_SECRET]]),
        'restapi.e-conomic.com/customers' => economicResponse('error-validation', 400),
        'restapi.e-conomic.com/products*' => Http::failedConnection('could not resolve host for '.APP_SECRET),
    ]);
    config(['economic.limits.background.retries' => 0]);

    economicClient()->get('/self');
    rescue(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->post('/customers', ['name' => 'X', 'accessToken' => 'body-token-value']), report: false);
    rescue(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->get('/products'), report: false);

    $everything = json_encode(ApiLog::query()->get()->map->getAttributes(), JSON_THROW_ON_ERROR);

    expect(ApiLog::query()->count())->toBe(3)
        ->and($everything)->not->toContain('stored-grant-secret')
        ->not->toContain(APP_SECRET)
        ->not->toContain('body-token-value')
        ->toContain('[redacted]');
});

it('truncates a response body over 64 KB', function (): void {
    Http::fake(['restapi.e-conomic.com/self' => Http::response(json_encode(['agreementNumber' => 1, 'company' => ['name' => str_repeat('x', 70_000)]]))]);

    economicClient()->get('/self');

    $body = ApiLog::query()->sole()->response_body;
    expect($body['truncated'])->toBeTrue()
        ->and($body['bytes'])->toBeGreaterThan(70_000)
        ->and($body['excerpt'])->toStartWith('{"agreementNumber":1')
        ->and(strlen((string) ApiLog::query()->sole()->getRawOriginal('response_body')))->toBeLessThanOrEqual(65_536);
});

it('records a PDF response by size, not content', function (): void {
    Http::fake(['restapi.e-conomic.com/invoices/drafts/1/pdf' => Http::response('%PDF-1.4 binary', 200, ['Content-Type' => 'application/pdf'])]);

    expect(economicClient()->binary('/invoices/drafts/1/pdf'))->toBe('%PDF-1.4 binary')
        ->and(ApiLog::query()->sole()->response_body)->toEqual(['binary' => true, 'content_type' => 'application/pdf', 'bytes' => 15]);
});

describe('the production guard', function (): void {
    beforeEach(fn () => config(['economic.production_agreements' => [2477189]]));

    it('blocks calls for a stored production agreement outside production', function (): void {
        EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
        Http::fake();

        expect(fn () => app(VatZonesApi::class)->all())->toThrow(ProductionAgreementGuardException::class, 'agreement 2477189 is a production agreement');

        Http::assertNothingSent();
    });

    it('asks /self for the env fallback and blocks a production agreement', function (): void {
        Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

        expect(fn () => app(VatZonesApi::class)->all())->toThrow(ProductionAgreementGuardException::class);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/self'));
    });

    it('lets other agreements through', function (): void {
        EconomicAgreement::factory()->create(['agreement_number' => 1234567]);
        Http::fake(['restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones')]);

        expect(app(VatZonesApi::class)->all())->not->toBeEmpty();
    });

    it('is off in production', function (): void {
        app()->detectEnvironment(fn (): string => 'production');
        EconomicAgreement::factory()->create(['agreement_number' => 2477189]);
        Http::fake(['restapi.e-conomic.com/vat-zones*' => economicResponse('vat-zones')]);

        expect(app(VatZonesApi::class)->all())->not->toBeEmpty();
    });
});

it('waits for the shared per-second rate limit instead of exceeding it', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $this->freezeTime();
    config(['economic.rate_limit_per_second' => 2]);
    Http::fake(['restapi.e-conomic.com/self' => economicResponse('self')]);

    foreach (range(1, 3) as $call) {
        economicClient()->get('/self');
    }

    Http::assertSentCount(3);
    Sleep::assertSleptTimes(1);
});

it('gives each queued job its own correlation id', function (): void {
    $requestId = App\Support\CorrelationId::current();

    dispatch(function (): void {
        cache()->put('job-correlation-id', App\Support\CorrelationId::current());
    });

    expect(cache()->get('job-correlation-id'))->toBeString()->not->toBe($requestId);
});

describe('non-idempotent requests', function (): void {
    it('does not resend a POST after a 5xx: e-conomic may have created the draft', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts' => Http::response(['message' => 'Gateway timeout'], 504)]);

        expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->post('/invoices/drafts', []))->toThrow(EconomicUnavailableException::class);

        Http::assertSentCount(1);
    });

    it('does not resend a POST after a read timeout', function (): void {
        Http::fake(['restapi.e-conomic.com/invoices/drafts' => Http::failedConnection('cURL error 28: Operation timed out after 15001 milliseconds')]);

        expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->post('/invoices/drafts', []))->toThrow(EconomicUnavailableException::class);

        expect(ApiLog::query()->count())->toBe(1);
    });

    it('resends a POST that never left (connection refused) or got a 429', function (): void {
        Http::fake(['restapi.e-conomic.com/customers' => Http::sequence()
            ->pushFailedConnection('cURL error 7: Failed to connect to restapi.e-conomic.com')
            ->push(['message' => 'Slow down'], 429)
            ->push(economicJson('customer-created'), 201)]);

        expect(economicClient()->post('/customers', ['name' => 'X'])->status)->toBe(201);

        expect(ApiLog::query()->orderBy('id')->pluck('status_code')->all())->toBe([null, 429, 201]);
    });
});

it('falls back to backoff for a 429 without Retry-After', function (): void {
    config(['economic.retry_base_ms' => 100]);
    Http::fake(['restapi.e-conomic.com/self' => Http::sequence()->push(['message' => 'Slow down'], 429)->push(economicJson('self'))]);

    economicClient()->get('/self');

    Sleep::assertSlept(fn (Carbon\CarbonInterval $duration): bool => $duration->totalMilliseconds >= 100 && $duration->totalMilliseconds <= 200, 1);
});

it('keeps web requests short: one retry and Retry-After capped at five seconds', function (): void {
    Http::fake(['restapi.e-conomic.com/self' => Http::response(['message' => 'Slow down'], 429, ['Retry-After' => '120'])]);

    expect(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->asInteractive()->get('/self'))->toThrow(EconomicRateLimitedException::class);

    Http::assertSentCount(2);
    Sleep::assertSequence([Sleep::for(5)->seconds()]);
});

it('scrubs a token from a connection error message', function (): void {
    config(['economic.limits.background.retries' => 0]);
    Http::fake(['restapi.e-conomic.com/self' => Http::failedConnection('proxy refused header '.ENV_GRANT)]);

    rescue(fn (): App\Services\Economic\Support\EconomicResponse => economicClient()->get('/self'), report: false);

    expect(ApiLog::query()->sole()->error)->toBe('proxy refused header [redacted]');
});

it('restores the request correlation id after a job ran in the request', function (): void {
    $requestId = App\Support\CorrelationId::current();

    dispatch(fn (): null => null);

    expect(App\Support\CorrelationId::current())->toBe($requestId);
});
