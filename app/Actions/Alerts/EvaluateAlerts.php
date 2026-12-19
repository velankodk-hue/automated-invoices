<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Alerts\AlertRegistry;
use App\Alerts\Contracts\AlertDetector;
use App\Alerts\Data\AlertSubject;
use App\Enums\AlertCondition;
use App\Enums\AlertKind;
use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Models\Alert;
use App\Support\Operations\TaskRuns;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One alert check (alerts:check every 5 minutes; GET /health when the scheduler looks dead).
 * Per condition it compares what holds now with the open alerts:
 * - a new subject opens an alert and notifies once;
 * - an open one that still holds reminds at most once a day (if the condition reminds);
 * - one that no longer holds is resolved, with an "all clear" for system-level conditions.
 * Per-hire conditions group: the new hires of one check are one notification, and their daily
 * reminder is one summary of every hire still open.
 *
 * @phpstan-type Counts array{opened: int, reminded: int, resolved: int, notified: int}
 * @phpstan-type Totals array{opened: int, reminded: int, resolved: int, notified: int, failed: int}
 */
final readonly class EvaluateAlerts
{
    public const int REMIND_AFTER_HOURS = 24;

    /** Shared by alerts:check and the /health fallback, so two checks never overlap. */
    public const string LOCK = 'alerts:check';

    public function __construct(
        private AlertRegistry $registry,
        private SendAlertNotification $send,
    ) {}

    /**
     * @return Totals|null null when another check is running
     */
    public function handle(): ?array
    {
        $lock = Cache::lock(self::LOCK, 600);

        if (! $lock->get()) {
            return null;
        }

        try {
            return $this->evaluateAll();
        } finally {
            $lock->release();
        }
    }

    /**
     * @return Totals
     */
    private function evaluateAll(): array
    {
        $startedAt = CarbonImmutable::now();
        $totals = ['opened' => 0, 'reminded' => 0, 'resolved' => 0, 'notified' => 0, 'failed' => 0];

        foreach ($this->registry->detectors() as $detector) {
            try {
                // One transaction per condition: if sending fails, the alerts it opened, reminded
                // or resolved roll back and the next check tries again (a mail may repeat; an
                // alert is never lost).
                $counts = DB::transaction(fn (): array => $this->evaluate($detector));
            } catch (Throwable $exception) {
                // One broken detector must not silence the others.
                report($exception);
                Log::error('Alert detector failed.', ['condition' => $detector->condition()->value, 'exception' => $exception::class]);
                $totals['failed']++;

                continue;
            }

            foreach ($counts as $name => $count) {
                $totals[$name] += $count;
            }
        }

        TaskRuns::record(TaskKey::AlertsCheck, $totals['failed'] > 0 ? TaskRunStatus::Failed : TaskRunStatus::Succeeded, $totals, $startedAt);

        return $totals;
    }

    /**
     * @return Counts
     */
    private function evaluate(AlertDetector $detector): array
    {
        $condition = $detector->condition();
        $now = CarbonImmutable::now();

        /** @var array<string, AlertSubject> $holding */
        $holding = [];

        foreach ($detector->detect() as $subject) {
            $holding[$subject->key] = $subject;
        }

        /** @var Collection<string, Alert> $open */
        $open = Alert::query()->where('condition', $condition)->whereNull('resolved_at')->orderBy('id')->get()->keyBy('subject_key');

        $opened = $this->open($condition, array_diff_key($holding, $open->all()), $now);
        $resolved = $open->diffKeys($holding)->values();
        $still = $open->intersectByKeys($holding)->values();

        foreach ($resolved as $alert) {
            $alert->update(['resolved_at' => $now]);
        }

        foreach ($still as $alert) {
            // Fresh values (minutes waited, failed job count) for the reminder's text.
            $alert->context = $holding[$alert->subject_key]->context;
        }

        $due = $condition->remindsDaily()
            ? $still->filter(static fn (Alert $alert): bool => $alert->last_notified_at === null || $alert->last_notified_at->lessThanOrEqualTo($now->subHours(self::REMIND_AFTER_HOURS)))->values()
            : new Collection;

        $notified = 0;
        $notified += $this->notify($condition, AlertKind::Opened, $opened);

        if ($due->isNotEmpty()) {
            // Per-hire: one summary of every hire still open, so the reminder is daily per condition.
            $remind = $condition->isPerHire() ? $still : $due;
            $remind->each(static fn (Alert $alert): bool => $alert->update(['last_notified_at' => $now, 'context' => $alert->context]));
            $notified += $this->notify($condition, AlertKind::Reminder, $remind);
        }

        if ($condition->isSystemLevel()) {
            $notified += $this->notify($condition, AlertKind::Resolved, $resolved);
        }

        return ['opened' => $opened->count(), 'reminded' => $due->isEmpty() ? 0 : ($condition->isPerHire() ? $still->count() : $due->count()), 'resolved' => $resolved->count(), 'notified' => $notified];
    }

    /**
     * @param  array<string, AlertSubject>  $subjects
     * @return Collection<int, Alert>
     */
    private function open(AlertCondition $condition, array $subjects, CarbonImmutable $now): Collection
    {
        $alerts = new Collection;

        foreach ($subjects as $subject) {
            $alerts->push(Alert::query()->create([
                'condition' => $condition,
                'subject_key' => $subject->key,
                'context' => $subject->context,
                'opened_at' => $now,
                'last_notified_at' => $now,
            ]));
        }

        return $alerts;
    }

    /**
     * @param  Collection<int, Alert>  $alerts
     */
    private function notify(AlertCondition $condition, AlertKind $kind, Collection $alerts): int
    {
        if ($alerts->isEmpty()) {
            return 0;
        }

        $contexts = array_values($alerts->map(static fn (Alert $alert): array => $alert->context ?? [])->all());

        if ($condition->isPerHire()) {
            return $this->send->handle($condition, $kind, $contexts);
        }

        $sent = 0;

        foreach ($contexts as $context) {
            $sent += $this->send->handle($condition, $kind, [$context]);
        }

        return $sent;
    }
}
