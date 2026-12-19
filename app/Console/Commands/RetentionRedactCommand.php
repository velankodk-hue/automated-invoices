<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Retention\RedactPersonalData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily: redacts personal data in old source payloads, only while switched on in Settings →
 * Data retention. --dry-run counts the rows it would change, switched on or not.
 */
#[Signature('retention:redact {--dry-run : Only count the rows that would be redacted} {--months= : With --dry-run: preview another age in months than the setting}')]
#[Description('Redact personal data in source payloads older than the retention setting (irreversible)')]
final class RetentionRedactCommand extends Command
{
    public function handle(RedactPersonalData $redact): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $months = $this->option('months');

        if ($months !== null && (! $dryRun || ! ctype_digit((string) $months))) {
            $this->error('--months takes a whole number and works only with --dry-run.');

            return self::FAILURE;
        }

        $result = $redact->handle($dryRun, $months === null ? null : (int) $months);

        if (! $dryRun && ! $result['enabled']) {
            $this->info('Redaction is switched off (Settings → Data retention); nothing changed.');

            return self::SUCCESS;
        }

        $this->info(sprintf('%s received / served before %s.', $dryRun ? 'Dry run: rows' : 'Rows', $result['cutoff']));
        $this->table(
            ['Table', $dryRun ? 'Would redact' : 'Redacted'],
            [['raw_records', $result['raw_records']], ['billable_items', $result['billable_items']]],
        );

        if ($dryRun && ! $result['enabled']) {
            $this->comment('Redaction is switched off: the daily run changes nothing until it is switched on.');
        }

        return self::SUCCESS;
    }
}
