<?php

declare(strict_types=1);

namespace App\Services\Economic;

use App\Services\Economic\Exceptions\EconomicAuthenticationException;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Exceptions\EconomicRateLimitedException;
use App\Services\Economic\Exceptions\EconomicRequestException;
use App\Services\Economic\Exceptions\EconomicUnavailableException;
use App\Services\Economic\Exceptions\EconomicValidationException;
use App\Services\Economic\Exceptions\ProductionAgreementGuardException;
use App\Services\Economic\Support\ApiLogger;
use App\Services\Economic\Support\CredentialsResolver;
use App\Services\Economic\Support\EconomicCredentials;
use App\Services\Economic\Support\EconomicJson;
use App\Services\Economic\Support\EconomicResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use JsonException;

/**
 * The one place that talks HTTP to e-conomic's REST API. Adds the tokens, timeouts, a
 * shared rate limit and retries (connection errors, 429 and 5xx only), maps failures to
 * typed exceptions, writes every attempt to api_logs and refuses production agreements
 * outside production.
 */
final class EconomicClient
{
    /** Methods that are safe to send twice; anything else is only retried when e-conomic surely didn't act. */
    private const array IDEMPOTENT_METHODS = ['GET', 'HEAD', 'PUT', 'DELETE'];

    /** cURL errors raised before the request left this machine (resolve, connect): nothing was sent. */
    private const string NOT_SENT_PATTERN = '/cURL error (5|6|7):/';

    private ?EconomicCredentials $credentials = null;

    /** null: decide by context (a web request is interactive, console and queue are not). */
    private ?bool $interactive = null;

    /** Never re-send after a timeout or 5xx, whatever the method (see sendOnce()). */
    private bool $sendOnce = false;

    public function __construct(
        private readonly CredentialsResolver $resolver,
        private readonly ApiLogger $logger,
    ) {}

    /**
     * A copy that uses the given tokens instead of the stored ones (testing a new grant).
     */
    public function withCredentials(EconomicCredentials $credentials): self
    {
        $client = clone $this;
        $client->credentials = $credentials;

        return $client;
    }

    /**
     * A copy with the short limits of a web request (fewer retries, short waits), so a
     * Livewire call fails fast instead of holding the page for minutes.
     */
    public function asInteractive(bool $interactive = true): self
    {
        $client = clone $this;
        $client->interactive = $interactive;

        return $client;
    }

    /**
     * A copy that never re-sends a request whose outcome is unknown (timeout, 5xx), not even a
     * PUT: updating a draft is checked by a person instead of repeated blindly.
     */
    public function sendOnce(): self
    {
        $client = clone $this;
        $client->sendOnce = true;

        return $client;
    }

    /**
     * @param  array<string, string|int>  $query
     */
    public function get(string $path, array $query = [], ?Model $loggable = null): EconomicResponse
    {
        return $this->request('GET', $path, $query, null, $loggable);
    }

    /**
     * @param  array<array-key, mixed>  $payload  may hold EconomicAmount values
     */
    public function post(string $path, array $payload, ?Model $loggable = null): EconomicResponse
    {
        try {
            $json = EconomicJson::encode($payload);
        } catch (JsonException $exception) {
            throw new EconomicRequestException('The request body could not be encoded as JSON.', previous: $exception);
        }

        return $this->request('POST', $path, [], $json, $loggable);
    }

    /**
     * @param  array<array-key, mixed>  $payload  may hold EconomicAmount values
     */
    public function put(string $path, array $payload, ?Model $loggable = null): EconomicResponse
    {
        try {
            $json = EconomicJson::encode($payload);
        } catch (JsonException $exception) {
            throw new EconomicRequestException('The request body could not be encoded as JSON.', previous: $exception);
        }

        return $this->request('PUT', $path, [], $json, $loggable);
    }

    /**
     * Every object of a collection, following the pages (up to 1000 per page).
     *
     * @param  array<string, string|int>  $query
     * @return list<Support\Fields>
     */
    public function all(string $path, array $query = []): array
    {
        $items = [];
        $page = 0;

        do {
            $result = $this->get($path, [...$query, 'skippages' => $page, 'pagesize' => 1000])->page();
            array_push($items, ...$result['items']);
            $page++;
        } while ($result['hasNextPage']);

        return $items;
    }

    /**
     * Raw bytes, e.g. a draft's PDF.
     *
     * @throws EconomicException
     */
    public function binary(string $path, ?Model $loggable = null): string
    {
        return $this->request('GET', $path, [], null, $loggable, 'application/pdf, */*')->body;
    }

    /**
     * Whether the client can make calls at all (a connected agreement or the local fallback).
     */
    public function isConfigured(): bool
    {
        if ($this->credentials instanceof EconomicCredentials) {
            return true;
        }

        try {
            $this->resolver->resolve();

            return true;
        } catch (EconomicNotConnectedException) {
            return false;
        }
    }

    /**
     * @param  array<string, string|int>  $query
     *
     * @throws EconomicException
     */
    public function request(string $method, string $path, array $query = [], ?string $jsonBody = null, ?Model $loggable = null, string $accept = 'application/json'): EconomicResponse
    {
        $credentials = $this->credentials();

        if ($path !== '/self') {
            $this->guardAgainstProduction($credentials);
        }

        $response = $this->send($credentials, $method, $path, $query, $jsonBody, $loggable, $accept);

        if ($path === '/self') {
            $number = $response->fields()->nullableInt('agreementNumber');
            if ($number !== null) {
                $this->assertNotProduction($number);
            }
        }

        return $response;
    }

    /**
     * @param  array<string, string|int>  $query
     */
    private function send(EconomicCredentials $credentials, string $method, string $path, array $query, ?string $jsonBody, ?Model $loggable, string $accept = 'application/json'): EconomicResponse
    {
        $endpoint = $query === [] ? $path : $path.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $retries = $this->limit('retries');
        // A POST that timed out or got a 5xx may have been carried out: sending it again could
        // create a second draft or customer. The caller checks (findByReference) instead.
        $idempotent = ! $this->sendOnce && in_array($method, self::IDEMPOTENT_METHODS, true);

        for ($attempt = 0; ; $attempt++) {
            $this->throttle($credentials);
            $started = hrtime(true);

            try {
                $response = $this->pendingRequest($credentials, $jsonBody, $accept)->send($method, $endpoint);
            } catch (ConnectionException $exception) {
                $this->log($credentials, $method, $endpoint, $jsonBody, $started, null, $exception->getMessage(), $loggable);

                if ($attempt < $retries && ($idempotent || preg_match(self::NOT_SENT_PATTERN, $exception->getMessage()) === 1)) {
                    $this->backoff($attempt);

                    continue;
                }

                throw new EconomicUnavailableException(__('e-conomic could not be reached: :reason', ['reason' => $exception->getMessage()]), previous: $exception);
            }

            $remoteLogId = $this->remoteLogId($response);
            $this->log($credentials, $method, $endpoint, $jsonBody, $started, $response, null, $loggable, $remoteLogId);

            if ($response->successful()) {
                return new EconomicResponse($response->status(), $response->body());
            }

            // A 429 means e-conomic refused before doing anything, so it is safe for every method.
            if ($attempt < $retries && ($response->status() === 429 || ($response->serverError() && $idempotent))) {
                $this->backoff($attempt, $response->status() === 429 ? $this->retryAfter($response) : null);

                continue;
            }

            throw $this->exceptionFor($response, $remoteLogId);
        }
    }

    private function pendingRequest(EconomicCredentials $credentials, ?string $jsonBody, string $accept): PendingRequest
    {
        $request = Http::baseUrl(rtrim((string) config('economic.rest_base_url'), '/'))
            ->timeout((int) config('economic.timeout'))
            ->connectTimeout((int) config('economic.connect_timeout'))
            ->accept($accept)
            ->withHeaders([
                'X-AppSecretToken' => $credentials->appSecretToken,
                'X-AgreementGrantToken' => $credentials->grantToken,
            ]);

        // withBody, not a data array: the body keeps amounts like 135.00 exactly as encoded.
        return $jsonBody === null ? $request : $request->withBody($jsonBody, 'application/json');
    }

    /**
     * A limit from config economic.limits.{web|background}.
     */
    private function limit(string $name): int
    {
        $profile = ($this->interactive ?? ! app()->runningInConsole()) ? 'web' : 'background';

        return max(0, (int) config(sprintf('economic.limits.%s.%s', $profile, $name)));
    }

    private function credentials(): EconomicCredentials
    {
        return $this->credentials ?? $this->resolver->resolve();
    }

    /**
     * Blocks until the shared per-second budget has room. The limiter lives in the cache
     * store, so web requests and queue workers share one budget per agreement.
     */
    private function throttle(EconomicCredentials $credentials): void
    {
        $key = 'economic-api:'.$credentials->fingerprint();
        $perSecond = max(1, (int) config('economic.rate_limit_per_second'));
        $waited = 0;

        while (! RateLimiter::attempt($key, $perSecond, static fn (): bool => true, 1)) {
            if ($waited >= $this->limit('max_rate_limit_wait_seconds')) {
                throw new EconomicRateLimitedException(__('Too many e-conomic calls at once. Try again shortly.'), 429);
            }

            $seconds = max(1, RateLimiter::availableIn($key));
            Sleep::for($seconds)->seconds();
            $waited += $seconds;
        }
    }

    /**
     * Exponential backoff with full jitter, or e-conomic's Retry-After when it sent one.
     */
    private function backoff(int $attempt, ?int $retryAfterSeconds = null): void
    {
        if ($retryAfterSeconds !== null) {
            Sleep::for(min($retryAfterSeconds, $this->limit('max_retry_after_seconds')))->seconds();

            return;
        }

        $base = max(1, (int) config('economic.retry_base_ms')) * (2 ** $attempt);
        Sleep::for($base + random_int(0, $base))->milliseconds();
    }

    /**
     * Only whole seconds are read; an HTTP-date Retry-After falls back to the normal backoff.
     */
    private function retryAfter(Response $response): ?int
    {
        $header = trim($response->header('Retry-After'));

        return preg_match('/^\d+$/', $header) === 1 ? (int) $header : null;
    }

    private function guardAgainstProduction(EconomicCredentials $credentials): void
    {
        if (! $this->guardIsActive()) {
            return;
        }

        // The env fallback has no stored number: ask /self once per token and remember it.
        $number = $credentials->agreementNumber ?? Cache::remember(
            'economic:agreement-number:'.$credentials->fingerprint(),
            now()->addHour(),
            fn (): int => $this->send($credentials, 'GET', '/self', [], null, null)->fields()->int('agreementNumber'),
        );

        $this->assertNotProduction($number);
    }

    private function assertNotProduction(int $agreementNumber): void
    {
        if ($this->guardIsActive() && in_array($agreementNumber, $this->productionAgreements(), true)) {
            throw ProductionAgreementGuardException::for($agreementNumber, (string) app()->environment());
        }
    }

    private function guardIsActive(): bool
    {
        return ! app()->isProduction() && $this->productionAgreements() !== [];
    }

    /**
     * @return list<int>
     */
    private function productionAgreements(): array
    {
        $numbers = config('economic.production_agreements', []);

        return is_array($numbers) ? array_values(array_filter($numbers, is_int(...))) : [];
    }

    private function exceptionFor(Response $response, ?string $logId): EconomicException
    {
        $body = $this->errorBody($response);
        $message = is_string($body['message'] ?? null) ? $body['message'] : sprintf('e-conomic answered HTTP %d.', $response->status());
        $status = $response->status();

        return match (true) {
            $status === 400 => new EconomicValidationException(
                $message,
                is_array($body['errors'] ?? null) ? $body['errors'] : [],
                is_string($body['developerHint'] ?? null) ? $body['developerHint'] : null,
                $logId,
            ),
            $status === 401, $status === 403 => new EconomicAuthenticationException($message, $status, $logId),
            $status === 404 => new EconomicNotFoundException($message, $status, $logId),
            $status === 429 => new EconomicRateLimitedException($message, $status, $logId),
            $status >= 500 => new EconomicUnavailableException($message, $status, $logId),
            default => new EconomicRequestException($message, $status, $logId),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function errorBody(Response $response): array
    {
        $decoded = json_decode($response->body(), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function remoteLogId(Response $response): ?string
    {
        if ($response->successful()) {
            return null;
        }

        $logId = $this->errorBody($response)['logId'] ?? null;

        return is_string($logId) && $logId !== '' ? $logId : null;
    }

    private function log(
        EconomicCredentials $credentials,
        string $method,
        string $endpoint,
        ?string $jsonBody,
        int|float $started,
        ?Response $response,
        ?string $error,
        ?Model $loggable,
        ?string $remoteLogId = null,
    ): void {
        $this->logger->record(
            method: $method,
            endpoint: $endpoint,
            requestBody: $jsonBody,
            status: $response?->status(),
            durationMs: (int) round((hrtime(true) - $started) / 1_000_000),
            responseBody: $response?->body(),
            contentType: $response?->header('Content-Type'),
            error: $error,
            remoteLogId: $remoteLogId,
            loggable: $loggable,
            secrets: $credentials->secrets(),
        );
    }
}
