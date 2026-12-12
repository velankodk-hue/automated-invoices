<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * One id per web request or queued job, written to every api_logs row so the calls made
 * for one action can be read together. Kept in hidden Context: it never reaches log output,
 * and a fresh one is set when each job starts (AppServiceProvider).
 */
final class CorrelationId
{
    private const string KEY = 'correlation_id';

    public static function current(): string
    {
        $id = Context::getHidden(self::KEY);

        return is_string($id) ? $id : self::refresh();
    }

    public static function refresh(): string
    {
        $id = (string) Str::uuid();
        Context::addHidden(self::KEY, $id);

        return $id;
    }
}
