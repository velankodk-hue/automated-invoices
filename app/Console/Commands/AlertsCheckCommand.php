<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Alerts\EvaluateAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every 5 minutes from the scheduler: opens, reminds and resolves alerts and sends their
 * notifications in this process (not through the queue, which may be what is stuck).
 */
#[Signature('alerts:check')]
#[Description('Check every alert condition and notify the people who should know')]
final class AlertsCheckCommand extends Command
{
    public function handle(EvaluateAlerts $evaluate): int
    {
        $counts = $evaluate->handle();

        if ($counts === null) {
            $this->info('Another alert check is running; skipped.');

            return self::SUCCESS;
        }

        $this->info(sprintf('Opened %d, reminded %d, resolved %d; %d notifications sent.', $counts['opened'], $counts['reminded'], $counts['resolved'], $counts['notified']));

        if ($counts['failed'] > 0) {
            $this->error(sprintf('%d alert conditions could not be checked; see the log.', $counts['failed']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
