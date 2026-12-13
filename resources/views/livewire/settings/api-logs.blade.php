<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <x-ui.search :label="__('Search the API log')" :placeholder="__('Path, correlation id or log id')" model="search" />

        <div class="w-40">
            <x-ui.select wire:model.live="serviceFilter" :options="$services" :placeholder="__('All services')" :aria-label="__('Service')" />
        </div>

        <x-ui.filter-pills :label="__('Outcome')">
            @foreach ($outcomes as $key => $label)
                <x-ui.filter-pill wire:key="outcome-{{ $key }}" wire:click="$set('outcomeFilter', '{{ $key }}')" :selected="$outcomeFilter === $key">{{ __($label) }}</x-ui.filter-pill>
            @endforeach
        </x-ui.filter-pills>

        <div class="flex items-center gap-2">
            <x-ui.date-input wire:model.live.debounce.400ms="from" :aria-label="__('From')" />
            <span class="text-text-muted">–</span>
            <x-ui.date-input wire:model.live.debounce.400ms="to" :aria-label="__('To')" />
        </div>
    </div>

    @if ($correlationFilter !== '')
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-text-secondary">{{ __('Showing the calls of one action') }}</span>
            <span class="font-mono text-xs text-text">{{ $correlationFilter }}</span>
            <x-ui.button variant="ghost" size="sm" icon="x-mark" wire:click="$set('correlationFilter', '')">{{ __('Show all calls') }}</x-ui.button>
        </div>
    @endif

    <x-ui.table :columns="7" :rows="$this->logs->count()" :label="__('API log')" min-width="min-w-200" max-height="max-h-[calc(100vh-380px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Service') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Method') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Path') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Duration') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('User') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Time') }}</x-ui.table.th>
        </x-slot:head>

        @foreach ($this->logs as $log)
            <x-ui.table.tr wire:key="log-{{ $log->id }}">
                <x-ui.table.td>{{ $log->service->label() }}</x-ui.table.td>
                <x-ui.table.td muted class="font-mono text-xs">{{ $log->method }}</x-ui.table.td>
                <x-ui.table.td header>
                    <button type="button" wire:click="openLog({{ $log->id }})" class="max-w-120 truncate text-left font-mono text-xs text-text hover:text-accent" title="{{ $log->endpoint }}">{{ $log->endpoint }}</button>
                </x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.status-pill :status="\App\Livewire\Settings\ApiLogs::toneFor($log->status_code)">{{ $log->status_code ?? __('No response') }}</x-ui.status-pill>
                </x-ui.table.td>
                <x-ui.table.td muted class="tabular-nums">{{ $log->duration_ms !== null ? __(':ms ms', ['ms' => $log->duration_ms]) : '—' }}</x-ui.table.td>
                <x-ui.table.td muted>{{ $log->user?->name ?? __('System') }}</x-ui.table.td>
                <x-ui.table.td muted><x-ui.datetime :value="$log->created_at" /></x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="document-text" :title="__('No API calls match')">{{ __('Try another filter.') }}</x-ui.empty-state>
        </x-slot:empty>

        <x-slot:footer>{{ __('Newest :count shown.', ['count' => \App\Livewire\Settings\ApiLogs::LIMIT]) }}</x-slot:footer>
    </x-ui.table>

    @php($selected = $this->selectedLog)
    <x-ui.bottom-sheet wire:model="showSheet" :title="$selected ? $selected->method.' '.$selected->endpoint : __('API call')" name="log-sheet">
        @if ($selected)
            <x-slot:meta>
                <x-ui.status-pill :status="\App\Livewire\Settings\ApiLogs::toneFor($selected->status_code)" size="md">{{ $selected->status_code ?? __('No response') }}</x-ui.status-pill>
                <span class="text-text-secondary">{{ $selected->service->label() }} · <x-ui.datetime :value="$selected->created_at" /></span>
            </x-slot:meta>

            <div class="flex flex-col gap-5">
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    <dt class="text-text-muted">{{ __('Duration') }}</dt>
                    <dd class="tabular-nums">{{ $selected->duration_ms !== null ? __(':ms ms', ['ms' => $selected->duration_ms]) : '—' }}</dd>
                    <dt class="text-text-muted">{{ __('User') }}</dt>
                    <dd>{{ $selected->user?->name ?? __('System') }}</dd>
                    <dt class="text-text-muted">{{ __('Correlation id') }}</dt>
                    <dd class="font-mono text-xs">{{ $selected->correlation_id ?? '—' }}</dd>
                    @if ($this->relatedActivityId)
                        <dt class="text-text-muted">{{ __('Activity') }}</dt>
                        <dd><x-ui.link :href="route('settings', ['tab' => 'logs', 'logs' => 'activity', 'entry' => $this->relatedActivityId])" class="font-medium text-accent hover:underline">{{ __('Open the activity entry') }}</x-ui.link></dd>
                    @endif
                    <dt class="text-text-muted">{{ __('e-conomic log id') }}</dt>
                    <dd class="font-mono text-xs">{{ $selected->remote_log_id ?? '—' }}</dd>
                </dl>

                @if ($selected->error)
                    <x-ui.alert variant="danger" :title="__('Error')">{{ $selected->error }}</x-ui.alert>
                @endif

                <div class="grid gap-5 lg:grid-cols-2">
                    @foreach (['request_body' => __('Request'), 'response_body' => __('Response')] as $attribute => $heading)
                        <x-ui.card muted>
                            <x-ui.section-heading>{{ $heading }}</x-ui.section-heading>
                            @if ($selected->{$attribute} === null)
                                <p class="mt-3 text-sm text-text-muted">{{ __('No body.') }}</p>
                            @else
                                <pre class="mt-3 max-h-120 overflow-auto font-mono text-xs whitespace-pre-wrap break-all text-text">{{ json_encode($selected->{$attribute}, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                            @endif
                        </x-ui.card>
                    @endforeach
                </div>
            </div>
        @endif
    </x-ui.bottom-sheet>
</div>
