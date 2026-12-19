<?php

declare(strict_types=1);

use App\Jobs\QueueDraftsJob;
use App\Jobs\RecheckBlockersJob;
use App\Jobs\RefreshAgreementCurrenciesJob;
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
