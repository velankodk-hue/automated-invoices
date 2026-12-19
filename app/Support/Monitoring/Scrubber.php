<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * Removes secrets and personal data from what leaves the app for logs and Sentry: tokens,
 * passwords, Authorization headers, emails, phone numbers and the people in hire payloads
 * (passengers, bookers, chauffeurs). Keys are matched by name, so a whole payload, booker or
 * passenger list goes at once; strings lose emails, bearer tokens and SQL bindings (a query
 * exception's message repeats the values, which for ingest is the raw payload).
 */
final class Scrubber
{
    public const string MARK = '[scrubbed]';

    private const string SENSITIVE_KEYS = '/token|password|passwd|secret|authorization|cookie|grant|api[_-]?key|session|passenger|booker|chauffeur|phone|mobile|e-?mail|payload|request_body|response_body|recipient/i';

    private const string EMAIL = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';

    public static function isSensitiveKey(int|string $key): bool
    {
        return is_string($key) && preg_match(self::SENSITIVE_KEYS, $key) === 1;
    }

    /**
     * Decoded data of any shape (request data, log context, breadcrumb metadata).
     */
    public static function value(mixed $value, int|string|null $key = null, int $depth = 0): mixed
    {
        if ($key !== null && self::isSensitiveKey($key)) {
            return $value === null || $value === '' ? $value : self::MARK;
        }

        if ($depth > 12) {
            return self::MARK;
        }

        return match (true) {
            is_string($value) => self::string($value),
            is_array($value) => self::array($value, $depth + 1),
            $value instanceof Throwable => self::throwable($value),
            default => $value,
        };
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public static function array(array $values, int $depth = 0): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = self::value($value, $key, $depth);
        }

        return $values;
    }

    public static function string(string $value): string
    {
        // Laravel's query exception: "… (Connection: mysql, …, SQL: insert into … values (…))".
        $value = (string) preg_replace('/(\bSQL: ).*$/s', '$1'.self::MARK.')', $value);
        $value = (string) preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/=|\-]+/', 'Bearer '.self::MARK, $value);
        // Secrets in URLs: invitation and password-reset links, and signed or token query values.
        $value = (string) preg_replace('#/(invitation|reset-password)/[^/?\s"\']+#', '/$1/'.self::MARK, $value);
        $value = (string) preg_replace('/([?&](?:token|signature|code)=)[^&\s"\']+/i', '$1'.self::MARK, $value);
        $value = (string) preg_replace(self::EMAIL, '[email]', $value);

        // Long digit runs with separators, as phone numbers are written (+45 12 34 56 78).
        return (string) preg_replace('/\+\d[\d \-]{6,}\d/', '[phone]', $value);
    }

    /**
     * A throwable as a log context can show it: class, scrubbed message, place and trace
     * without arguments. A query exception keeps its SQL with placeholders.
     *
     * @return array{class: class-string, message: string, code: int|string, file: string, trace: string, previous?: array<string, mixed>}
     */
    public static function throwable(Throwable $exception): array
    {
        $message = $exception instanceof QueryException
            ? self::string((string) $exception->getPrevious()?->getMessage()).' (SQL: '.$exception->getSql().')'
            : self::string($exception->getMessage());

        $scrubbed = [
            'class' => $exception::class,
            'message' => $message,
            'code' => $exception->getCode(),
            'file' => $exception->getFile().':'.$exception->getLine(),
            'trace' => self::trace($exception),
        ];

        if ($exception->getPrevious() instanceof Throwable && ! $exception instanceof QueryException) {
            $scrubbed['previous'] = self::throwable($exception->getPrevious());
        }

        return $scrubbed;
    }

    public static function throwableMessage(Throwable $exception): string
    {
        return self::throwable($exception)['message'];
    }

    /** Frames without their arguments, which can hold any value. */
    private static function trace(Throwable $exception): string
    {
        $lines = [];

        foreach ($exception->getTrace() as $index => $frame) {
            $lines[] = sprintf('#%d %s%s%s()', $index, isset($frame['file']) ? $frame['file'].'('.($frame['line'] ?? '?').'): ' : '', isset($frame['class']) ? $frame['class'].($frame['type'] ?? '::') : '', $frame['function']);
        }

        return implode("\n", $lines);
    }
}
