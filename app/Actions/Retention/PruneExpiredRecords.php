<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Enums\TaskKey;
use App\Models\ApiLog;
use App\Settings\RetentionSettings;
use App\Support\Operations\TaskRuns;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deletes operational data older than its retention setting: API logs, failed jobs and
 * notifications. Nothing else: invoices, hires, mappings, merchant charge decisions and the
 * activity log are accounting records and are never pruned here. A dry run only counts.
 */
final readonly class PruneExpiredRecords
{
    public const int CHUNK = 1000;

    /** @var list<string> */
    public const array TARGETS = ['api_logs', 'failed_jobs', 'notifications'];

    public function __construct(private RetentionSettings $settings) {}

    /**
     * @return array<string, int|null> rows deleted (or that would be) per target; null = switched off
     */
    public function handle(bool $dryRun = false): array
    {
        $startedAt = CarbonImmutable::now();
        $now = CarbonImmutable::now();

        $counts = [
            'api_logs' => $this->settings->api_logs_enabled
                ? $this->prune((new ApiLog)->prunable()->toBase(), $dryRun)
                : null,
            'failed_jobs' => $this->settings->failed_jobs_enabled
                ? $this->prune($this->failedJobs()->where('failed_at', '<', $now->subDays($this->settings->failed_jobs_days)), $dryRun)
                : null,
            'notifications' => $this->settings->notifications_enabled
                ? $this->prune(DB::table('notifications')->where('created_at', '<', $now->subDays($this->settings->notifications_days)), $dryRun)
                : null,
        ];

        if (! $dryRun) {
            Log::info('Retention prune finished.', $counts);
            TaskRuns::record(TaskKey::RetentionPrune, result: $counts, startedAt: $startedAt);
        }

        return $counts;
    }

    private function prune(Builder $query, bool $dryRun): int
    {
        if ($dryRun) {
            return $query->count();
        }

        $deleted = 0;

        do {
            $batch = (clone $query)->limit(self::CHUNK)->delete();
            $deleted += $batch;
        } while ($batch === self::CHUNK);

        return $deleted;
    }

    private function failedJobs(): Builder
    {
        $database = config('queue.failed.database');

        return DB::connection(is_string($database) ? $database : null)->table((string) config('queue.failed.table', 'failed_jobs'));
    }
}
