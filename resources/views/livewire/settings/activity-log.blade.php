@php($presenter = \App\Support\AuditEntryPresenter::class)
<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <div class="w-52">
            <x-ui.select wire:model.live="userFilter" :options="$users" :placeholder="__('All users')" :aria-label="__('User')" />
        </div>

        <div class="w-64">
            <x-ui.select wire:model.live="eventFilter" :options="$events" :placeholder="__('All events')" :aria-label="__('Event')" />
        </div>

        <div class="flex items-center gap-2">
            <x-ui.date-input wire:model.live="from" :aria-label="__('From')" />
            <span class="text-text-muted">–</span>
            <x-ui.date-input wire:model.live="to" :aria-label="__('To')" />
        </div>
    </div>

    <x-ui.table :columns="5" :rows="$this->entries->count()" :label="__('Activity')" min-width="min-w-200" max-height="max-h-[calc(100vh-380px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Time') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('User') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Event') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Subject') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Details') }}</x-ui.table.th>
        </x-slot:head>

        @foreach ($this->entries as $entry)
            <x-ui.table.tr wire:key="entry-{{ $entry->id }}">
                <x-ui.table.td muted><x-ui.datetime :value="$entry->created_at" /></x-ui.table.td>
                <x-ui.table.td>{{ $presenter::causer($entry) }}</x-ui.table.td>
                <x-ui.table.td header>
                    <button type="button" wire:click="openEntry({{ $entry->id }})" class="text-left font-medium text-text hover:text-accent">{{ $presenter::event($entry) }}</button>
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $presenter::subject($entry) }}</x-ui.table.td>
                <x-ui.table.td muted><span class="block max-w-120 truncate" title="{{ $presenter::summary($entry) }}">{{ $presenter::summary($entry) }}</span></x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="clipboard-document-list" :title="__('No activity matches')">{{ __('Try another filter.') }}</x-ui.empty-state>
        </x-slot:empty>

        <x-slot:footer>{{ __('Newest :count shown.', ['count' => \App\Livewire\Settings\ActivityLog::LIMIT]) }}</x-slot:footer>
    </x-ui.table>

    @php($selected = $this->selectedEntry)
    <x-ui.bottom-sheet wire:model="showSheet" :title="$selected ? $presenter::event($selected) : __('Activity')" name="activity-sheet">
        @if ($selected)
            <x-slot:meta>
                <span class="text-text-secondary">{{ $presenter::causer($selected) }} · <x-ui.datetime :value="$selected->created_at" /></span>
            </x-slot:meta>

            <div class="flex flex-col gap-5">
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    <dt class="text-text-muted">{{ __('Subject') }}</dt>
                    <dd>{{ $presenter::subject($selected) }}</dd>
                    @foreach ($presenter::details($selected) as $key => $value)
                        <dt class="font-mono text-xs text-text-muted">{{ $key }}</dt>
                        <dd class="break-all">{{ $value }}</dd>
                    @endforeach
                </dl>

                @if ($correlationId = $presenter::correlationId($selected))
                    <div>
                        <x-ui.button variant="secondary" icon="arrow-top-right-on-square" :href="route('settings', ['tab' => 'logs', 'logs' => 'api', 'correlation' => $correlationId])" wire:navigate>{{ __('View API calls') }}</x-ui.button>
                    </div>
                @endif
            </div>
        @endif
    </x-ui.bottom-sheet>
</div>
