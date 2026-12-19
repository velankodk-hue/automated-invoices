<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Concerns\HasValues;

/**
 * Background tasks whose last run is recorded in task_runs, for the dashboard's system health
 * and the health endpoint.
 */
enum TaskKey: string
{
    use HasValues;

    case Scheduler = 'scheduler';
    case QueueHeartbeatDefault = 'queue_heartbeat_default';
    case QueueHeartbeatEconomic = 'queue_heartbeat_economic';
    case NightlyRecheck = 'nightly_recheck';
    case AlertsCheck = 'alerts_check';
    case RetentionPrune = 'retention_prune';
    case Redaction = 'redaction';
    case Backup = 'backup';

    public static function queueHeartbeat(string $queue): self
    {
        return $queue === 'economic' ? self::QueueHeartbeatEconomic : self::QueueHeartbeatDefault;
    }

    public function label(): string
    {
        return match ($this) {
            self::Scheduler => __('Scheduler'),
            self::QueueHeartbeatDefault => __('Queue worker (default)'),
            self::QueueHeartbeatEconomic => __('Queue worker (e-conomic)'),
            self::NightlyRecheck => __('Nightly re-check'),
            self::AlertsCheck => __('Alert check'),
            self::RetentionPrune => __('Data retention prune'),
            self::Redaction => __('Personal data redaction'),
            self::Backup => __('Backup'),
        };
    }
}
