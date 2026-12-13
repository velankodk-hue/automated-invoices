<?php

declare(strict_types=1);

namespace App\Services\Economic\Support;

use App\Enums\ApiService;
use App\Models\ApiLog;
use App\Support\CorrelationId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use JsonException;

/**
 * Writes one api_logs row per HTTP attempt. Tokens never get here (they travel in headers,
 * which aren't logged); as a second line of defence every known token value is scrubbed
 * from every logged string, and token-like keys in bodies are redacted.
 */
final class ApiLogger
{
    private const string REDACTED = '[redacted]';

    /**
     * @param  list<string>  $secrets
     */
    public function record(
        string $method,
        string $endpoint,
        ?string $requestBody,
        ?int $status,
        int $durationMs,
        ?string $responseBody,
        ?string $contentType,
        ?string $error,
        ?string $remoteLogId,
        ?Model $loggable,
        array $secrets,
    ): ApiLog {
        $log = new ApiLog([
            'service' => ApiService::Economic,
            'method' => $method,
            'endpoint' => $this->scrub(mb_strcut($endpoint, 0, 2048), $secrets),
            'status_code' => $status,
            'duration_ms' => $durationMs,
            'request_body' => $this->scrubArray($this->requestBody($requestBody), $secrets),
            'response_body' => $this->scrubArray($this->responseBody($responseBody, $contentType), $secrets),
            'error' => $error === null ? null : $this->scrub($error, $secrets),
            'correlation_id' => CorrelationId::current(),
            'remote_log_id' => $remoteLogId === null ? null : mb_strcut($remoteLogId, 0, 64),
            'user_id' => $this->actorId(),
        ]);

        if ($loggable instanceof Model) {
            $log->loggable()->associate($loggable);
        }

        $log->save();

        return $log;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function requestBody(?string $body): ?array
    {
        if ($body === null || $body === '') {
            return null;
        }

        if (strlen($body) > $this->maxBytes()) {
            return ['truncated' => true, 'bytes' => strlen($body), 'excerpt' => $this->excerpt($body)];
        }

        try {
            // EconomicJson keeps amounts as sent ("135.00"); plain json_decode would log 135.
            return $this->redactKeys(EconomicJson::decode($body));
        } catch (JsonException) {
            return ['raw' => mb_scrub($body)];
        }
    }

    /**
     * JSON as sent when it fits; otherwise a marked excerpt, so the row stays readable.
     *
     * @return array<array-key, mixed>|null
     */
    private function responseBody(?string $body, ?string $contentType): ?array
    {
        if ($body === null || $body === '') {
            return null;
        }

        $bytes = strlen($body);

        // No Content-Type says nothing; only a declared non-JSON, non-text type is binary.
        if ($contentType !== null && $contentType !== '' && ! str_contains($contentType, 'json') && ! str_starts_with($contentType, 'text/')) {
            return ['binary' => true, 'content_type' => $contentType, 'bytes' => $bytes];
        }

        if ($bytes > $this->maxBytes()) {
            return ['truncated' => true, 'bytes' => $bytes, 'excerpt' => $this->excerpt($body)];
        }

        try {
            return $this->redactKeys(EconomicJson::decode($body));
        } catch (JsonException) {
            return ['raw' => mb_scrub($body)];
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function redactKeys(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/token|secret|password/i', $key) === 1) {
                $data[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $data[$key] = $this->redactKeys($value);
            }
        }

        return $data;
    }

    /**
     * @param  array<array-key, mixed>|null  $data
     * @param  list<string>  $secrets
     * @return array<array-key, mixed>|null
     */
    private function scrubArray(?array $data, array $secrets): ?array
    {
        if ($data === null) {
            return null;
        }

        array_walk_recursive($data, function (mixed &$value) use ($secrets): void {
            if (is_string($value)) {
                $value = $this->scrub($value, $secrets);
            }
        });

        return $data;
    }

    /**
     * @param  list<string>  $secrets
     */
    private function scrub(string $text, array $secrets): string
    {
        $secrets = array_filter($secrets, fn (string $secret): bool => $secret !== '');

        return $secrets === [] ? $text : str_replace($secrets, self::REDACTED, $text);
    }

    /**
     * The start of an oversized body. Half the limit, so JSON escaping of the excerpt (quotes,
     * backslashes, unicode) can't push the stored value past the limit.
     */
    private function excerpt(string $body): string
    {
        return mb_scrub(mb_strcut($body, 0, intdiv($this->maxBytes(), 2)));
    }

    private function maxBytes(): int
    {
        return (int) config('economic.log_response_max_bytes', 65_536);
    }

    /**
     * The signed-in user whose request made the call. A queued job has no actor, even when
     * the sync driver runs it inside that user's request; commands have nobody signed in.
     */
    private function actorId(): ?int
    {
        if (CorrelationId::inJob()) {
            return null;
        }

        $id = Auth::id();

        return is_int($id) ? $id : null;
    }
}
