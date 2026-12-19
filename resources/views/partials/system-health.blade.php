{{--
    Dashboard → System health (settings.manage). From our own database, cache and queues; the
    e-conomic status is the one its last call or test left.
    Expects: $health (SystemHealth), $runs (task runs keyed by TaskKey value), $economicJobs.
--}}
@php
    use App\Enums\TaskKey;
    use App\Enums\Tone;
    use App\Livewire\Pages\Dashboard;

    $run = static fn (TaskKey $key) => $runs->get($key->value);
    $resultLine = static function ($taskRun): string {
        if ($taskRun === null || $taskRun->last_result === null) {
            return '';
        }

        return collect($taskRun->last_result)
            ->reject(static fn ($value, $name): bool => $name === 'cutoff')
            ->map(static fn ($value, $name): string => Dashboard::resultLabel((string) $name).': '.($value === null ? __('off') : (is_bool($value) ? ($value ? __('yes') : __('no')) : $value)))
            ->implode(' · ');
    };
@endphp

<x-ui.card>
    <div class="flex items-center justify-between gap-3">
        <x-ui.section-heading>{{ __('System health') }}</x-ui.section-heading>
        <span class="text-xs text-text-muted">{{ __('Checked') }} <x-ui.datetime :value="$health->checkedAt" /></span>
    </div>

    <dl class="mt-3 grid gap-x-6 text-sm md:grid-cols-2">
        <div class="flex items-start justify-between gap-3 border-b border-border py-2.5">
            <dt class="text-text-muted">{{ __('e-conomic connection') }}</dt>
            <dd class="text-right">
                @if ($health->economicStatus === null)
                    <x-ui.status-pill status="attention">{{ __('Not connected') }}</x-ui.status-pill>
                @else
                    <x-ui.status-pill :status="$health->economicStatus->tone()">{{ $health->economicStatus->label() }}</x-ui.status-pill>
                @endif
                <span class="block text-xs text-text-muted">{{ __('Last test') }}: <x-ui.datetime :value="$health->economicLastTestedAt" /></span>
            </dd>
        </div>

        <div class="flex items-start justify-between gap-3 border-b border-border py-2.5">
            <dt class="text-text-muted">{{ __('Scheduler') }}</dt>
            <dd class="text-right">
                <x-ui.status-pill :status="$health->schedulerStale ? Tone::Danger : Tone::Done">{{ $health->schedulerStale ? __('Not running') : __('Running') }}</x-ui.status-pill>
                <span class="block text-xs text-text-muted">{{ __('Last heartbeat') }}: {{ Dashboard::age($health->schedulerAgeSeconds) }}</span>
            </dd>
        </div>

        @foreach ($health->queues as $queue)
            <div class="flex items-start justify-between gap-3 border-b border-border py-2.5" wire:key="queue-{{ $queue->name }}">
                <dt class="text-text-muted">{{ __('Queue :name', ['name' => $queue->name]) }}</dt>
                <dd class="text-right">
                    <x-ui.status-pill :status="$queue->stuck ? Tone::Danger : ($queue->heartbeatStale ? Tone::Attention : Tone::Done)">
                        {{ $queue->stuck ? __('Stuck') : ($queue->heartbeatStale ? __('No worker') : __('Moving')) }}
                    </x-ui.status-pill>
                    <span class="block text-xs text-text-muted tabular-nums">
                        {{ __(':count pending', ['count' => $queue->pending]) }}
                        @if ($queue->oldestPendingSeconds !== null)
                            · {{ __('oldest waits :minutes min', ['minutes' => intdiv($queue->oldestPendingSeconds, 60)]) }}
                        @endif
                        · {{ __('worker') }}: {{ Dashboard::age($queue->heartbeatAgeSeconds) }}
                    </span>
                </dd>
            </div>
        @endforeach

        <div class="flex items-start justify-between gap-3 border-b border-border py-2.5">
            <dt class="text-text-muted">{{ __('Failed jobs') }}</dt>
            <dd class="text-right tabular-nums">
                <x-ui.status-pill :status="$health->failedJobsLast24h > 0 ? Tone::Danger : Tone::Done">{{ __(':count in the last 24 hours', ['count' => $health->failedJobsLast24h]) }}</x-ui.status-pill>
                <span class="block text-xs text-text-muted">{{ __(':count kept in total', ['count' => $health->failedJobs]) }}</span>
            </dd>
        </div>

        @foreach ([TaskKey::NightlyRecheck, TaskKey::AlertsCheck, TaskKey::RetentionPrune, TaskKey::Redaction, TaskKey::Backup] as $key)
            @php($taskRun = $run($key))
            <div class="flex items-start justify-between gap-3 border-b border-border py-2.5" wire:key="task-{{ $key->value }}">
                <dt class="text-text-muted">{{ $key->label() }}</dt>
                <dd class="text-right">
                    @if ($taskRun === null)
                        <span class="text-text-muted">{{ __('Not run yet') }}</span>
                    @else
                        <x-ui.status-pill :status="$taskRun->last_status?->tone() ?? Tone::Neutral">{{ $taskRun->last_status?->label() }}</x-ui.status-pill>
                        <span class="block text-xs text-text-muted"><x-ui.datetime :value="$taskRun->last_finished_at" />@if ($resultLine($taskRun) !== '') · {{ $resultLine($taskRun) }}@endif</span>
                    @endif
                </dd>
            </div>
        @endforeach

        <div class="flex items-start justify-between gap-3 border-b border-border py-2.5">
            <dt class="text-text-muted">{{ __('Duplicate-check index') }}</dt>
            <dd class="text-right text-xs text-text-muted">
                @if ($economicJobs['index_running'])
                    <x-ui.status-pill status="queued">{{ __('Running') }}</x-ui.status-pill>
                @endif
                <span class="block"><x-ui.datetime :value="$economicJobs['index_finished_at']" />@if ($economicJobs['index_count'] !== null) · {{ __(':count invoices in :seconds s', ['count' => $economicJobs['index_count'], 'seconds' => $economicJobs['index_seconds'] ?? 0]) }}@endif</span>
            </dd>
        </div>

        <div class="flex items-start justify-between gap-3 border-b border-border py-2.5">
            <dt class="text-text-muted">{{ __('Currency refresh') }}</dt>
            <dd class="text-right text-xs text-text-muted"><x-ui.datetime :value="$economicJobs['currencies_refreshed_at']" /></dd>
        </div>
    </dl>
</x-ui.card>
