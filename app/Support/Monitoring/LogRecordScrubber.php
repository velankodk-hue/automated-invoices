<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Every log record's message, context and extra pass the Scrubber before a handler writes
 * them, so no token, payload or person's data reaches a log file or Sentry's log channel,
 * also from an exception the framework reports.
 */
final class LogRecordScrubber implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: Scrubber::string($record->message),
            context: Scrubber::array($record->context),
            extra: Scrubber::array($record->extra),
        );
    }
}
