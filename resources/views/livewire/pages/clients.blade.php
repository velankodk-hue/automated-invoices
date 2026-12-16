<div class="contents">
    <x-ui.page-header
        :title="__('Clients')"
        :subtitle="__('CDS clients and the e-conomic customers they are linked to.')"
        :search="__('Search clients')"
        :search-placeholder="__('Name, client code or email')"
        search-model="search"
    />

    @unless ($this->agreement)
        <x-ui.alert variant="warning" :title="__('e-conomic is not connected')">{{ __('Connect e-conomic in Settings before linking clients.') }}</x-ui.alert>
    @endunless

    @php($counts = $this->counts)
    <x-ui.tabs :label="__('Clients')">
        @foreach ($tabs as $key => $label)
            <x-ui.tabs.tab
                wire:key="tab-{{ $key }}"
                wire:click="setTab('{{ $key }}')"
                :active="$tab === $key"
                :count="$key === 'go-live' ? ($counts['unlinked'] ?: null) : $counts[$key]"
                :attention="in_array($key, ['unlinked', 'go-live'], true)"
                controls="clients-panel"
            >{{ $label }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div class="flex flex-wrap items-end gap-3">
        @if ($this->sources->count() > 1)
            <div class="w-40">
                <x-ui.field :label="__('Source')" for="client-source" name="sourceFilter">
                    <x-ui.select id="client-source" name="sourceFilter" wire:model.live="sourceFilter" :options="$this->sources->pluck('name', 'key')->all()" :placeholder="__('All sources')" />
                </x-ui.field>
            </div>
        @endif
        <div class="w-48">
            <x-ui.field :label="__('Flag')" for="client-flag" name="flagFilter">
                <x-ui.select id="client-flag" name="flagFilter" wire:model.live="flagFilter" :options="['adhoc' => __('Ad hoc'), 'pays-by-link' => __('Pays by link'), 'none' => __('No flags')]" :placeholder="__('Any flag')" />
            </x-ui.field>
        </div>
        @if ($search !== '' || $sourceFilter !== '' || $flagFilter !== '')
            <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</x-ui.button>
        @endif

        @if ($tab === 'go-live')
            @php($progress = $this->lookupProgress)
            <div class="ml-auto flex flex-wrap items-center gap-2" role="toolbar" aria-label="{{ __('Go-live matching') }}">
                @if ($progress && $progress['done'] < $progress['total'])
                    <span class="text-sm text-text-secondary" wire:poll.5s="refreshList" role="status">
                        {{ __('Lookups done: :done of :total', $progress) }}
                    </span>
                @endif
                @if ($pollUntil > now()->getTimestamp())
                    <span class="text-sm text-text-secondary" wire:poll.5s="refreshList" role="status">{{ __('Linking exact matches…') }}</span>
                @endif
                <x-ui.button variant="secondary" size="sm" icon="magnifying-glass" wire:click="findAllCandidates" :disabled="! $this->agreement">{{ __('Find candidates for all unlinked') }}</x-ui.button>
                <x-ui.button size="sm" wire:click="linkAllExact" wire:confirm="{{ __('Link every unlinked client that has exactly one exact name and email match?') }}" :disabled="! $this->agreement">{{ __('Link all exact matches') }}</x-ui.button>
            </div>
        @endif
    </div>

    @php($clients = $this->clients)
    <div id="clients-panel" role="tabpanel">
        @if ($tab === 'go-live')
            <div class="flex flex-col gap-3">
                @forelse ($clients as $client)
                    <x-ui.card wire:key="golive-{{ $client->id }}" data-golive="{{ $client->external_code }}">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                            <div class="flex min-w-0 flex-col gap-0.5 text-sm">
                                <button type="button" wire:click="openClient({{ $client->id }})" class="text-left font-semibold text-text hover:text-accent">{{ $client->name }}</button>
                                <span class="text-text-muted"><span class="font-mono">{{ $client->external_code }}</span> · {{ $client->email ?? \App\Support\Format::EMPTY }} · {{ trans_choice(':count open hire|:count open hires', $client->open_hires_count, ['count' => $client->open_hires_count]) }}</span>
                            </div>
                            <div class="flex flex-col gap-2 lg:w-1/2">
                                @forelse ($client->candidates() as $candidate)
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm" wire:key="golive-{{ $client->id }}-{{ $candidate->number }}">
                                        <span class="flex flex-wrap items-center gap-2">
                                            <span><span class="font-mono tabular-nums">{{ $candidate->number }}</span> · {{ $candidate->name }}</span>
                                            <span class="text-text-muted">{{ $candidate->email }}</span>
                                            @if ($candidate->exact)<x-ui.status-pill status="done">{{ __('Exact match') }}</x-ui.status-pill>@endif
                                            @if ($candidate->barred)<x-ui.status-pill status="danger">{{ __('Barred') }}</x-ui.status-pill>@endif
                                        </span>
                                        @unless ($candidate->barred)
                                            <x-ui.button size="sm" variant="secondary" wire:click="linkCandidate({{ $client->id }}, {{ $candidate->number }})">{{ __('Link') }}</x-ui.button>
                                        @endunless
                                    </div>
                                @empty
                                    <span class="text-sm text-text-muted">{{ $client->candidates_checked_at ? __('No candidates found.') : __('Not looked up yet.') }}</span>
                                @endforelse
                                <div class="flex flex-wrap gap-2">
                                    <x-ui.button size="sm" variant="ghost" wire:click="$dispatch('link-customer', { clientId: {{ $client->id }} })">{{ __('Search…') }}</x-ui.button>
                                    @can(\App\Enums\Permission::CustomersCreate->value)
                                        <x-ui.button size="sm" variant="ghost" wire:click="$dispatch('create-customer', { clientId: {{ $client->id }} })">{{ __('Create customer') }}</x-ui.button>
                                    @endcan
                                </div>
                            </div>
                        </div>
                    </x-ui.card>
                @empty
                    <x-ui.empty-state icon="users" :title="__('Every client is linked')">{{ __('Nothing to match.') }}</x-ui.empty-state>
                @endforelse
            </div>
        @else
            <x-ui.table :columns="8" :rows="$clients->total()" :label="__('Clients')" min-width="min-w-275">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Source') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Client code') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Email') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('e-conomic customer') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Match method') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Flags') }}</x-ui.table.th>
                    <x-ui.table.th align="right">{{ __('Open hires') }}</x-ui.table.th>
                </x-slot:head>

                @foreach ($clients as $client)
                    @php($mapping = $client->customerMappings->first())
                    <x-ui.table.tr wire:key="client-{{ $client->id }}">
                        <x-ui.table.td muted>{{ $client->source->name }}</x-ui.table.td>
                        <x-ui.table.td header>
                            <button type="button" wire:click="openClient({{ $client->id }})" class="font-mono text-sm font-semibold text-text hover:text-accent">{{ $client->external_code }}</button>
                        </x-ui.table.td>
                        <x-ui.table.td>{{ $client->name }}</x-ui.table.td>
                        <x-ui.table.td muted>{{ $client->email ?? \App\Support\Format::EMPTY }}</x-ui.table.td>
                        <x-ui.table.td>
                            @if ($mapping)
                                <span class="font-mono tabular-nums">{{ $mapping->economic_customer_number }}</span> · {{ $mapping->economic_customer_name }}
                            @else
                                <span class="text-text-muted">{{ __('Not linked') }}</span>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td muted>{{ $mapping?->match_method->label() ?? \App\Support\Format::EMPTY }}</x-ui.table.td>
                        <x-ui.table.td>
                            <span class="flex flex-wrap gap-1">
                                @if ($client->is_adhoc)<x-ui.status-pill>{{ __('Ad hoc') }}</x-ui.status-pill>@endif
                                @if ($client->may_pay_by_link)<x-ui.status-pill status="queued">{{ __('Pays by link') }}</x-ui.status-pill>@endif
                                @if ($client->is_excluded)<x-ui.status-pill status="attention">{{ __('Excluded') }}</x-ui.status-pill>@endif
                            </span>
                        </x-ui.table.td>
                        <x-ui.table.td class="text-right tabular-nums">
                            @if ($client->open_hires_count > 0)
                                <x-ui.link :href="route('hires', ['status' => 'all', 'client' => $client->id])" navigate>{{ $client->open_hires_count }}</x-ui.link>
                            @else
                                0
                            @endif
                        </x-ui.table.td>
                    </x-ui.table.tr>
                @endforeach

                <x-slot:empty>
                    <x-ui.empty-state icon="users" :title="__('No clients here')">{{ __('Try another tab or filter.') }}</x-ui.empty-state>
                </x-slot:empty>
            </x-ui.table>
        @endif
    </div>

    {{ $clients->links() }}

    <x-ui.bottom-sheet wire:model="showSheet" :title="$this->selectedName ?? __('Client')" name="client-sheet">
        @if ($showSheet && $selectedClient !== '')
            <livewire:clients.client-sheet :client-id="(int) $selectedClient" :key="'client-sheet-'.$selectedClient" />
        @endif
    </x-ui.bottom-sheet>

    <livewire:clients.customer-linker />
</div>
