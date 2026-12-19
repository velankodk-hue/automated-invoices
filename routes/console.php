<?php

declare(strict_types=1);

use App\Enums\TaskKey;
use App\Jobs\QueueDraftsJob;
use App\Jobs\QueueHeartbeatJob;
use App\Jobs\RecheckBlockersJob;
use App\Jobs\RefreshAgreementCurrenciesJob;
use App\Support\Operations\TaskRuns;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The agreement's currencies, stored for the currency rule (it never reads an expiring cache).
Schedule::job(new RefreshAgreementCurrenciesJob)->dailyAt('02:00')->onOneServer();

// Safety net (spec §1.4): every open hire is checked again each night.
Schedule::job(RecheckBlockersJob::all())->dailyAt('02:30')->onOneServer();

// Drafts for hires still queued (switch on) and hires whose draft job was lost (resumed).
Schedule::job(new QueueDraftsJob(includeStuck: true))->dailyAt('02:45')->onOneServer();

// The duplicate-check index (economic_invoice_texts) and any duplicate check still pending.
Schedule::command('duplicates:check')->dailyAt('03:00')->onOneServer();

// Heartbeats (phase 9): the scheduler itself, and one job per queue that proves a worker takes
// jobs from it. The dashboard and GET /health read their age.
Schedule::call(static fn () => TaskRuns::record(TaskKey::Scheduler))->everyMinute()->name('scheduler-heartbeat');

foreach (config('operations.queues') as $queue) {
    Schedule::job(new QueueHeartbeatJob($queue))->everyMinute()->name('queue-heartbeat-'.$queue)->onOneServer();
}

// Alerts: in this process, never through the queue (which may be what is stuck).
Schedule::command('alerts:check')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

// Retention (RetentionSettings): old logs, failed jobs and notifications; then personal data in
// source payloads, which does nothing until redaction is switched on.
Schedule::command('retention:prune')->dailyAt('04:00')->onOneServer();
Schedule::command('retention:redact')->dailyAt('04:30')->onOneServer();

// Backups (spatie/laravel-backup, docs/operations.md): only where BACKUP_ENABLED=true, so a
// developer machine or CI never dumps its database.
if (config('operations.backups_enabled') === true) {
    Schedule::command('backup:clean')->dailyAt('01:00')->onOneServer();
    Schedule::command('backup:run')->dailyAt('01:30')->onOneServer();
    Schedule::command('backup:monitor')->dailyAt('07:00')->onOneServer();
}
