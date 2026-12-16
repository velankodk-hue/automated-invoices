<div class="contents">
    <x-ui.page-header :title="__('Imports')" :subtitle="__('Every batch received from an import source, with what was accepted and rejected.')" />

    @php($invoiceIndex = $this->invoiceIndex)
    @if ($invoiceIndex)
        <x-ui.alert variant="info" :title="__('Duplicate-check index')" data-invoice-index>
            @if ($invoiceIndex['running'])
                <span wire:poll.5s role="status">{{ __('Fetching e-conomic invoices: :fetched of :total.', ['fetched' => $invoiceIndex['fetched'], 'total' => $invoiceIndex['total']]) }}</span>
            @elseif ($invoiceIndex['finished_at'])
                {{ __('Last updated') }} <x-ui.datetime :value="\Carbon\CarbonImmutable::parse($invoiceIndex['finished_at'])" />
                · {{ trans_choice(':count invoice fetched in :seconds s.|:count invoices fetched in :seconds s.', (int) $invoiceIndex['last_count'], ['count' => (int) $invoiceIndex['last_count'], 'seconds' => (int) $invoiceIndex['last_seconds']]) }}
            @else
                {{ __('Not built yet. It is built in the background; hires inside the duplicate-check window wait for it.') }}
            @endif
        </x-ui.alert>
    @endif

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-3">
            @if ($this->sources->count() > 1)
                <div class="w-44">
                    <x-ui.select id="source-filter" wire:model.live="sourceFilter" :options="$this->sources->pluck('name', 'key')->all()" :placeholder="__('All sources')" :aria-label="__('Source')" />
                </div>
            @endif

            <x-ui.filter-pills :label="__('Status')">
                <x-ui.filter-pill wire:key="status-all" wire:click="$set('statusFilter', '')" :selected="$statusFilter === ''">{{ __('All') }}</x-ui.filter-pill>
                @foreach ($statuses as $value => $label)
                    <x-ui.filter-pill wire:key="status-{{ $value }}" wire:click="$set('statusFilter', '{{ $value }}')" :selected="$statusFilter === $value">{{ $label }}</x-ui.filter-pill>
                @endforeach
            </x-ui.filter-pills>
        </div>

        @php($batches = $this->batches)
        <x-ui.table :columns="13" :label="__('Imports')" min-width="min-w-300" max-height="max-h-[calc(100vh-340px)]">
            <x-slot:head>
                <x-ui.table.th>{{ __('Started') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Source') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Window') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Received') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('New') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Duplicate') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Updated') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Changed after draft') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Deferred') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Rejected') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Checksum') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Finished') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
            </x-slot:head>

            @foreach ($batches as $batch)
                <x-ui.table.tr wire:key="batch-{{ $batch->id }}">
                    <x-ui.table.td header>
                        <button type="button" wire:click="openBatch('{{ $batch->ulid }}')" class="text-left text-text hover:text-accent">
                            <x-ui.datetime :value="$batch->started_at" />
                        </button>
                    </x-ui.table.td>
                    <x-ui.table.td>{{ $batch->source->name }}</x-ui.table.td>
                    <x-ui.table.td muted class="whitespace-nowrap tabular-nums">{{ \App\Livewire\Pages\Imports::windowLabel($batch) }}</x-ui.table.td>
                    @if ($batch->batch_count === 0)
                        {{-- A run with nothing new: it sent no records, but it ran. --}}
                        <x-ui.table.td muted class="text-right whitespace-nowrap">{{ __('0 records') }}</x-ui.table.td>
                        <x-ui.table.td colspan="6"></x-ui.table.td>
                    @else
                        @foreach (['received_count', 'accepted_count', 'duplicate_count', 'updated_count', 'changed_after_draft_count', 'deferred_count', 'rejected_count'] as $counter)
                            <x-ui.table.td class="text-right tabular-nums" :muted="$batch->{$counter} === 0">{{ $batch->{$counter} }}</x-ui.table.td>
                        @endforeach
                    @endif
                    <x-ui.table.td>
                        @if ($batch->checksum_match === true)
                            <span class="text-done-text" title="{{ __('Matches what the source declared') }}">✓<span class="sr-only">{{ __('Matches') }}</span></span>
                        @elseif ($batch->checksum_match === false)
                            <span class="font-semibold text-danger" title="{{ __('Differs from what the source declared') }}">✗<span class="sr-only">{{ __('Differs') }}</span></span>
                        @else
                            <span class="text-text-muted" title="{{ __('Not checked yet') }}">–<span class="sr-only">{{ __('Not checked yet') }}</span></span>
                        @endif
                    </x-ui.table.td>
                    <x-ui.table.td muted><x-ui.datetime :value="$batch->finished_at" /></x-ui.table.td>
                    <x-ui.table.td>
                        <x-ui.status-pill :status="\App\Livewire\Pages\Imports::statusTone($batch->status)">{{ $batch->status->label() }}</x-ui.status-pill>
                    </x-ui.table.td>
                </x-ui.table.tr>
            @endforeach

            <x-slot:empty>
                <x-ui.empty-state icon="arrow-down-tray" :title="__('No imports yet')">{{ __('Batches appear here when the scheduled task sends hires.') }}</x-ui.empty-state>
            </x-slot:empty>
        </x-ui.table>

        {{ $batches->links() }}
    </div>

    @php($selected = $this->batch)
    <x-ui.bottom-sheet wire:model="showSheet" :title="$selected ? __('Import :date', ['date' => \App\Support\Format::datetime($selected->started_at)]) : __('Import')" name="batch-sheet">
        @if ($selected)
            <x-slot:meta>
                <x-ui.status-pill :status="\App\Livewire\Pages\Imports::statusTone($selected->status)" size="md">{{ $selected->status->label() }}</x-ui.status-pill>
                <span class="text-text-secondary">{{ $selected->source->name }} · {{ $selected->creator?->name ?? \App\Support\Format::EMPTY }}</span>
            </x-slot:meta>

            <div class="flex flex-col gap-5">
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    <dt class="text-text-muted">{{ __('Run id') }}</dt>
                    <dd class="font-mono text-xs">{{ $selected->client_run_id ?? \App\Support\Format::EMPTY }}</dd>
                    <dt class="text-text-muted">{{ __('Window') }}</dt>
                    <dd class="tabular-nums">{{ \App\Livewire\Pages\Imports::windowLabel($selected) }}</dd>
                    <dt class="text-text-muted">{{ __('Parts') }}</dt>
                    <dd class="tabular-nums">{{ __(':received of :declared received', ['received' => $selected->batches_received, 'declared' => $selected->batch_count]) }}</dd>
                    <dt class="text-text-muted">{{ __('Declared') }}</dt>
                    <dd class="tabular-nums">
                        {{ $selected->declared_row_count ?? \App\Support\Format::EMPTY }}
                        @if ($selected->declared_total_minor !== null)
                            · {{ \App\Support\Format::amount($selected->declared_total_minor, $selected->source->default_currency) }}
                        @endif
                    </dd>
                </dl>

                @php($records = $this->records)
                <x-ui.table :columns="6" :label="__('Records')" min-width="min-w-200" max-height="max-h-[60vh]">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Ref') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Received') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Result') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Scope') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Reason') }}</x-ui.table.th>
                        <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                    </x-slot:head>

                    @foreach ($records as $record)
                        <x-ui.table.tr wire:key="record-{{ $record->id }}">
                            <x-ui.table.td header class="font-mono text-xs">{{ $record->external_ref ?? \App\Support\Format::EMPTY }}</x-ui.table.td>
                            <x-ui.table.td muted><x-ui.datetime :value="$record->received_at" /></x-ui.table.td>
                            <x-ui.table.td>
                                <x-ui.status-pill :status="\App\Livewire\Pages\Imports::recordTone($record)">{{ $record->status->label() }}</x-ui.status-pill>
                            </x-ui.table.td>
                            <x-ui.table.td>
                                {{-- The hire's current scope; rejected records made no hire. --}}
                                @if ($record->billableItem && $record->status !== \App\Enums\RawRecordStatus::Rejected)
                                    @if ($record->billableItem->trip_scope_resolved_at === null)
                                        <span class="text-xs text-text-muted">{{ __('Pending') }}</span>
                                    @else
                                        <x-ui.scope-chip :scope="\App\Livewire\Pages\Imports::scopeChip($record->billableItem->trip_scope)" />
                                    @endif
                                @else
                                    <span class="text-text-muted">{{ \App\Support\Format::EMPTY }}</span>
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td>
                                @if ($record->reason_code)
                                    <span class="text-sm text-text">{{ $record->reason_code->label() }}</span>
                                    <span class="text-xs text-text-muted">· {{ $record->reason_code->isDataError() ? __('Data error') : __('Filtered out') }}</span>
                                @endif
                                @if ($record->errors)
                                    <ul class="mt-1 flex flex-col gap-0.5 text-xs text-text-secondary">
                                        @foreach ($record->errors as $error)
                                            <li wire:key="record-{{ $record->id }}-error-{{ $loop->index }}">
                                                @if (is_array($error))
                                                    <span class="font-mono">{{ $error['field'] ?? '' }}</span>: {{ $error['message'] ?? '' }}
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </x-ui.table.td>
                            <x-ui.table.td class="text-right">
                                @if (\App\Actions\Ingest\RetransformRawRecord::isEligible($record))
                                    @can(\App\Enums\Permission::ItemsEdit->value)
                                        <x-ui.button variant="ghost" size="sm" icon="arrow-path" wire:click="retransform({{ $record->id }})">{{ __('Transform again') }}</x-ui.button>
                                    @endcan
                                @endif
                            </x-ui.table.td>
                        </x-ui.table.tr>
                    @endforeach

                    <x-slot:empty>{{ $selected->batch_count === 0 ? __('Nothing new in the window: the run sent 0 records.') : __('No records in this import.') }}</x-slot:empty>
                </x-ui.table>

                {{ $records->links() }}
            </div>
        @endif
    </x-ui.bottom-sheet>
</div>
