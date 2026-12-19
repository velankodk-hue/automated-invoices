<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

/**
 * Log channel tap (config/logging.php "tap"): adds the LogRecordScrubber to the channel.
 */
final class ScrubLogRecords
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor(new LogRecordScrubber);
        }
    }
}
