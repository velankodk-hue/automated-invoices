<?php

declare(strict_types=1);

/*
 * Thresholds for the dashboard's system health, the alerts (alerts:check) and the health
 * endpoint (docs/operations.md). The missed-run threshold is a setting instead
 * (Settings → Invoicing defaults, missed_run_alert_hours).
 */
return [
    // A queue whose oldest pending job waits longer than this is stuck.
    'queue_stuck_minutes' => (int) env('OPERATIONS_QUEUE_STUCK_MINUTES', 15),

    // The scheduler records a heartbeat every minute; older than this = not running.
    'scheduler_stale_minutes' => (int) env('OPERATIONS_SCHEDULER_STALE_MINUTES', 10),

    // Each queue's worker records a heartbeat job every minute; older than this = no worker.
    'queue_heartbeat_stale_minutes' => (int) env('OPERATIONS_QUEUE_HEARTBEAT_STALE_MINUTES', 10),

    // Import (MCP) tokens expiring within this many days are reported.
    'token_expiry_warning_days' => (int) env('OPERATIONS_TOKEN_EXPIRY_WARNING_DAYS', 30),

    // Hours between a source's expected runs (the daily CDS task): the dashboard's "next run".
    'expected_run_interval_hours' => 24,

    'dashboard_cache_seconds' => 60,
    'health_cache_seconds' => 30,

    // The queues Horizon runs (config/horizon.php).
    'queues' => ['default', 'economic'],

    // Schedules backup:clean, backup:run and backup:monitor (config/backup.php). Off on developer
    // machines and in CI; production turns it on once the backup disk is chosen.
    'backups_enabled' => (bool) env('BACKUP_ENABLED', false),

    // Bearer token for GET /health (uptime monitoring). Unset = the endpoint answers 404.
    'health_token' => env('HEALTH_CHECK_TOKEN'),
];
