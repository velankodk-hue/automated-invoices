<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * One id per web request or queued job, written to every api_logs row so the calls made
 * for one action can be read together. Kept in hidden Context: it never reaches log output,
 * and each job gets its own while it runs (AppServiceProvider).
 */
final class CorrelationId
{
    private const string KEY = 'correlation_id';

    /** @var list<string|null> ids of the requests or jobs a running job interrupted */
    private static array $suspended = [];

    public static function current(): string
    {
        $id = Context::getHidden(self::KEY);

        return is_string($id) ? $id : self::refresh();
    }

    /**
     * A job starts: it gets its own id. With the sync driver the job runs inside the web
     * request, so the request's id is kept aside and restored by endJob().
     */
    public static function startJob(): void
    {
        $id = Context::getHidden(self::KEY);
        self::$suspended[] = is_string($id) ? $id : null;
        self::refresh();
    }

    public static function endJob(): void
    {
        if (self::$suspended === []) {
            return;
        }

        $previous = array_pop(self::$suspended);

        if ($previous === null) {
            Context::forgetHidden(self::KEY);
        } else {
            Context::addHidden(self::KEY, $previous);
        }
    }

    /**
     * Whether a queued job is running (also with the sync driver, inside a web request).
     */
    public static function inJob(): bool
    {
        return self::$suspended !== [];
    }

    public static function refresh(): string
    {
        $id = (string) Str::uuid();
        Context::addHidden(self::KEY, $id);

        return $id;
    }
}
