<?php

declare(strict_types=1);

use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Support\Operations\TaskRuns;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;

it('records each backup\'s outcome for the dashboard', function (object $event, TaskRunStatus $status): void {
    event($event);

    expect(TaskRuns::find(TaskKey::Backup))->last_status->toBe($status)->last_result->toBe(['disk' => 'backups']);
})->with([
    'succeeded' => [fn (): object => new BackupWasSuccessful('backups', 'Automated Invoices'), TaskRunStatus::Succeeded],
    'failed' => [fn (): object => new BackupHasFailed(new Exception('Disk full'), 'backups', 'Automated Invoices'), TaskRunStatus::Failed],
]);

it('schedules backups only where they are switched on', function (): void {
    $commands = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($event): string => (string) $event->command)->implode("\n");

    expect($commands)->not->toContain('backup:run');
});
