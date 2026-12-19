<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Support\Operations\TaskRuns;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;

/**
 * The last backup's outcome for the dashboard's system health (task_runs). The mail on a
 * failure comes from spatie/laravel-backup itself.
 */
final class RecordBackupResult
{
    public function handle(BackupWasSuccessful|BackupHasFailed $event): void
    {
        TaskRuns::record(
            TaskKey::Backup,
            $event instanceof BackupWasSuccessful ? TaskRunStatus::Succeeded : TaskRunStatus::Failed,
            ['disk' => $event->diskName],
        );
    }
}
