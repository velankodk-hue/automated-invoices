<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * How long operational data is kept, and when personal data in source payloads is redacted
 * (retention:prune, retention:redact). Defaults from client-questions A4, which the
 * accountant still has to confirm; redaction is off until then. Accounting records
 * (invoices, hires, mappings, merchant charge decisions, the activity log) are never pruned.
 */
final class RetentionSettings extends Settings
{
    public bool $api_logs_enabled;

    public int $api_logs_days;

    public bool $failed_jobs_enabled;

    public int $failed_jobs_days;

    public bool $notifications_enabled;

    public int $notifications_days;

    /** Irreversible: names, phones and emails of passengers, bookers and chauffeurs become "[redacted]". */
    public bool $redaction_enabled;

    public int $redaction_after_months;

    public static function group(): string
    {
        return 'retention';
    }
}
