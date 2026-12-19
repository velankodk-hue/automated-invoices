<div class="contents">
    <x-ui.page-header :title="__('Dashboard')" :subtitle="__('What needs a person today, and how the last imports went.')" />

    @if ($this->showsHires)
    @php($data = $this->data)
    @php($counts = $data->counts)

    @foreach ($data->sources as $source)
        @if ($source->overdue)
            <x-ui.alert variant="danger" :title="__('No import from :source for over :hours hours', ['source' => $source->name, 'hours' => $data->missedRunAlertHours])">
                {{ __('The last import finished :last. Check the scheduled import task.', ['last' => \App\Support\Format::datetime($source->lastImportAt)]) }}
                <x-slot:actions>
                    <x-ui.link :href="route('imports')" class="font-semibold underline">{{ __('Open Imports') }}</x-ui.link>
                </x-slot:actions>
            </x-ui.alert>
        @endif
    @endforeach

    <div class="grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] gap-3">
        <x-ui.stat-tile :label="__('Needs attention')" :value="$counts->blocked" variant="attention" :href="route('hires', ['status' => 'attention'])" />
        <x-ui.stat-tile
            :label="__('Queued')"
            :value="$counts->queued"
            variant="queued"
            :hint="$this->draftsPaused() ? __('Drafts paused') : ($counts->creatingDraft > 0 ? __(':count being created', ['count' => $counts->creatingDraft]) : null)"
            :href="route('hires', ['status' => 'queued'])"
        />
        <x-ui.stat-tile :label="__('Drafts created today')" :value="$counts->draftsCreatedToday" variant="done" :href="$this->canViewInvoices() ? $this->todayInvoicesUrl() : null" />
        <x-ui.stat-tile :label="__('Failed')" :value="$counts->failed" variant="danger" :href="route('hires', ['status' => 'failed'])" />
        <x-ui.stat-tile :label="__('Changed after draft')" :value="$counts->changedAfterDraft" variant="attention" :href="route('hires', ['status' => 'changed'])" />
        <x-ui.stat-tile :label="__('Total mismatch')" :value="$counts->totalMismatch" variant="danger" :href="$this->canViewInvoices() ? route('invoices', ['tab' => 'mismatch']) : null" />
        <x-ui.stat-tile :label="__('Unexpected VAT')" :value="$counts->unexpectedVat" variant="danger" :href="$this->canViewInvoices() ? route('invoices', ['tab' => 'vat']) : null" />
    </div>

    <div class="grid gap-3 lg:grid-cols-2">
        <x-ui.card>
            <x-ui.section-heading>{{ __('Last import per source') }}</x-ui.section-heading>
            <div class="mt-3 divide-y divide-border">
                @forelse ($data->sources as $source)
                    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-2.5 text-sm" wire:key="source-{{ $loop->index }}">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $source->name }}</p>
                            <p class="text-text-muted">
                                {{ __('Last import') }}: <x-ui.datetime :value="$source->lastImportAt" />
                                · {{ __('Next expected') }}: <x-ui.datetime :value="$source->nextExpectedAt" />
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            @if ($source->batchUlid !== null)
                                <x-ui.link :href="route('imports', ['batch' => $source->batchUlid])" class="tabular-nums text-text-muted hover:text-accent">
                                    {{ __(':received received · :accepted accepted · :rejected rejected', ['received' => $source->received, 'accepted' => $source->accepted, 'rejected' => $source->rejected]) }}
                                </x-ui.link>
                                @if ($source->checksumMatch === true)
                                    <span class="text-done-text" title="{{ __('Matches what the source declared') }}">✓<span class="sr-only">{{ __('Checksum matches') }}</span></span>
                                @elseif ($source->checksumMatch === false)
                                    <span class="font-semibold text-danger" title="{{ __('Differs from what the source declared') }}">✗<span class="sr-only">{{ __('Checksum differs') }}</span></span>
                                @endif
                                @if ($source->batchStatus !== null)
                                    <x-ui.status-pill :status="\App\Livewire\Pages\Imports::statusTone($source->batchStatus)">{{ $source->batchStatus->label() }}</x-ui.status-pill>
                                @endif
                            @else
                                <span class="text-text-muted">{{ __('No imports yet') }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="py-2.5 text-sm text-text-muted">{{ __('No active sources.') }}</p>
                @endforelse
            </div>
        </x-ui.card>

        <x-ui.card>
            <x-ui.section-heading>{{ __('Your blockers') }}</x-ui.section-heading>
            <div class="mt-3 divide-y divide-border">
                @forelse ($this->yourBlockers as $row)
                    <x-ui.link
                        :href="route('hires', ['status' => 'attention', 'blocker' => $row['type']->value])"
                        class="flex items-center justify-between gap-3 py-2.5 text-sm text-text hover:text-accent"
                        wire:key="blocker-{{ $row['type']->value }}"
                    >
                        <span>{{ $row['type']->label() }}</span>
                        <x-ui.badge :count="$row['hires']" />
                    </x-ui.link>
                @empty
                    <p class="py-2.5 text-sm text-text-muted">{{ __('Nothing waits for you.') }}</p>
                @endforelse
            </div>
        </x-ui.card>
    </div>

    @elseif (! $this->showsSystemHealth)
        <x-ui.empty-state icon="squares-2x2" :title="__('Nothing to show here')">{{ __('Your role has no access to hires. Use the menu to open the pages you can use.') }}</x-ui.empty-state>
    @endif

    @if ($this->showsSystemHealth)
        @include('partials.system-health', ['health' => $this->health, 'runs' => $this->taskRuns, 'economicJobs' => $this->economicJobs])
    @endif
</div>
