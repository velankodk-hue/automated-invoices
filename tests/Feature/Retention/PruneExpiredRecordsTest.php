<?php

declare(strict_types=1);

use App\Enums\TaskKey;
use App\Models\ApiLog;
use App\Models\BillableItem;
use App\Models\Invoice;
use App\Settings\RetentionSettings;
use App\Support\Operations\TaskRuns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function failedJobAt(DateTimeInterface $at): void
{
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'RuntimeException', 'failed_at' => $at]);
}

function notificationAt(DateTimeInterface $at): void
{
    DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'alert', 'notifiable_type' => 'user', 'notifiable_id' => 1, 'data' => '{}', 'created_at' => $at, 'updated_at' => $at]);
}

function expiredAndKeptRows(): void
{
    ApiLog::factory()->create(['created_at' => now()->subDays(181)]);
    ApiLog::factory()->create(['created_at' => now()->subDays(179)]);
    failedJobAt(now()->subDays(31));
    failedJobAt(now()->subDays(29));
    notificationAt(now()->subDays(91));
    notificationAt(now()->subDays(89));
}

it('deletes what is older than each setting and keeps the rest', function (): void {
    expiredAndKeptRows();

    $this->artisan('retention:prune')->assertSuccessful();

    expect(ApiLog::query()->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('notifications')->count())->toBe(1)
        ->and(TaskRuns::find(TaskKey::RetentionPrune)?->last_result)->toBe(['api_logs' => 1, 'failed_jobs' => 1, 'notifications' => 1]);
});

it('only counts on a dry run', function (): void {
    expiredAndKeptRows();

    $this->artisan('retention:prune', ['--dry-run' => true])->assertSuccessful();

    expect(app(App\Actions\Retention\PruneExpiredRecords::class)->handle(dryRun: true))->toBe(['api_logs' => 1, 'failed_jobs' => 1, 'notifications' => 1])
        ->and(ApiLog::query()->count())->toBe(2)
        ->and(DB::table('failed_jobs')->count())->toBe(2)
        ->and(DB::table('notifications')->count())->toBe(2)
        ->and(TaskRuns::find(TaskKey::RetentionPrune))->toBeNull();
});

it('follows the configured periods and skips what is switched off', function (): void {
    expiredAndKeptRows();
    app(RetentionSettings::class)->fill(['api_logs_days' => 30, 'failed_jobs_enabled' => false, 'notifications_enabled' => false])->save();

    expect(app(App\Actions\Retention\PruneExpiredRecords::class)->handle())->toBe(['api_logs' => 2, 'failed_jobs' => null, 'notifications' => null])
        ->and(DB::table('failed_jobs')->count())->toBe(2)
        ->and(DB::table('notifications')->count())->toBe(2);
});

it('never deletes accounting records, however old', function (): void {
    $this->travelTo(now()->subYears(10));
    $invoice = Invoice::factory()->draftCreated()->create();
    $this->travelBack();

    $this->artisan('retention:prune')->assertSuccessful();

    expect(Invoice::query()->count())->toBe(1)
        ->and(BillableItem::query()->whereKey($invoice->billable_item_id)->exists())->toBeTrue();
});
