<div class="contents">
    <x-ui.page-header
        :title="__('Hires')"
        :subtitle="__('Completed work from CDS. Anything without blockers becomes a draft invoice in e-conomic.')"
        :search="__('Search hires')"
        :search-placeholder="__('Hire ref, booking or client')"
        search-model="search"
    >
        <x-slot:actions>
            @can(\App\Enums\Permission::BlockersResolveMerchantCharge->value)
                <x-ui.button variant="secondary" :href="route('payment-links')" navigate>{{ __('Record payment link') }}</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @php($counts = $this->statusCounts)
    <x-ui.filter-pills :label="__('Status')">
        @foreach ($filters as $filter)
            <x-ui.filter-pill
                wire:key="status-{{ $filter->value }}"
                wire:click="setStatus('{{ $filter->value }}')"
                :selected="$activeFilter === $filter"
                :count="$counts[$filter->value] ?? 0"
                :attention="$filter->highlightsCount()"
            >{{ $filter->label() }}</x-ui.filter-pill>
        @endforeach
    </x-ui.filter-pills>

    @php($blockerCounts = $this->blockerCounts)
    <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3" role="group" aria-label="{{ __('Blockers') }}">
        @foreach (\App\Enums\BlockerType::cases() as $type)
            @php($count = $blockerCounts[$type->value] ?? 0)
            @if ($count > 0 || in_array($type, \App\Livewire\Pages\Hires::CARDS, true))
                <x-ui.blocker-card
                    wire:key="card-{{ $type->value }}"
                    wire:click="filterByBlocker('{{ $type->value }}')"
                    :label="$type->label()"
                    :count="$count"
                    :hint="$count > 0
                        ? ($blockerFilter === $type->value ? __('Showing these hires · click to clear') : trans_choice(':count hire|:count hires', $count, ['count' => $count]).' · '.__('Needs: :permission', ['permission' => $type->permission()->label()]))
                        : __('Nothing blocked')"
                    :aria-pressed="$blockerFilter === $type->value ? 'true' : 'false'"
                    class="{{ $blockerFilter === $type->value ? 'ring-2 ring-accent' : '' }}"
                />
            @endif
        @endforeach
    </div>

    <div class="flex flex-wrap items-end gap-3">
        @if ($this->sources->count() > 1)
            <div class="w-40">
                <x-ui.field :label="__('Source')" for="hire-source" name="sourceFilter">
                    <x-ui.select id="hire-source" name="sourceFilter" wire:model.live="sourceFilter" :options="$this->sources->pluck('name', 'key')->all()" :placeholder="__('All sources')" />
                </x-ui.field>
            </div>
        @endif
        <div class="w-56">
            <x-ui.field :label="__('Client')" for="hire-client" name="clientFilter">
                <x-ui.select id="hire-client" name="clientFilter" wire:model.live="clientFilter" :options="$this->clients" :placeholder="__('All clients')" />
            </x-ui.field>
        </div>
        <div class="w-52">
            <x-ui.field :label="__('Blocker')" for="hire-blocker" name="blockerFilter">
                <x-ui.select id="hire-blocker" name="blockerFilter" wire:model.live="blockerFilter" :options="collect(\App\Enums\BlockerType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])->all()" :placeholder="__('Any blocker')" />
            </x-ui.field>
        </div>
        <div class="w-36">
            <x-ui.field :label="__('Scope')" for="hire-scope" name="scopeFilter">
                <x-ui.select id="hire-scope" name="scopeFilter" wire:model.live="scopeFilter" :options="[\App\Enums\TripScope::Domestic->value => __('DK'), \App\Enums\TripScope::International->value => __('Intl'), \App\Enums\TripScope::Unresolved->value => __('Unresolved')]" :placeholder="__('Any scope')" />
            </x-ui.field>
        </div>
        <div class="w-40">
            <x-ui.field :label="__('Pickup from')" for="hire-from" name="pickupFrom">
                <x-ui.date-input id="hire-from" name="pickupFrom" wire:model.live="pickupFrom" />
            </x-ui.field>
        </div>
        <div class="w-40">
            <x-ui.field :label="__('Pickup to')" for="hire-to" name="pickupTo">
                <x-ui.date-input id="hire-to" name="pickupTo" wire:model.live="pickupTo" />
            </x-ui.field>
        </div>
        @if ($search !== '' || $sourceFilter !== '' || $clientFilter !== '' || $blockerFilter !== '' || $scopeFilter !== '' || $pickupFrom !== '' || $pickupTo !== '')
            <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</x-ui.button>
        @endif
    </div>

    @if ($selected !== [])
        <div role="toolbar" aria-label="{{ __('Selected hires') }}" class="flex flex-wrap items-center gap-2.5">
            <span class="text-sm text-text-secondary">{{ trans_choice(':count selected|:count selected', count($selected), ['count' => count($selected)]) }}</span>
            <x-ui.button variant="secondary" size="sm" icon="arrow-path" wire:click="recheckSelected">{{ __('Re-check') }}</x-ui.button>
            @can(\App\Enums\Permission::ItemsExclude->value)
                <x-ui.button variant="secondary" size="sm" wire:click="openBulkExclude">{{ __('Exclude') }}</x-ui.button>
            @endcan
            @can(\App\Enums\Permission::InvoicesRetry->value)
                <x-ui.button variant="secondary" size="sm" wire:click="retrySelected">{{ __('Retry failed') }}</x-ui.button>
                @if ($this->draftsPaused)
                    <x-ui.button variant="secondary" size="sm" wire:click="createDrafts">{{ __('Create drafts now') }}</x-ui.button>
                @endif
            @endcan
        </div>
    @endif

    @if ($this->draftsPaused && ($this->statusCounts['queued'] ?? 0) > 0)
        <x-ui.alert variant="info" :title="__('Drafts paused')">
            {{ trans_choice(':count hire is queued and waits: automatic drafts are off (Settings → Invoicing defaults).|:count hires are queued and wait: automatic drafts are off (Settings → Invoicing defaults).', $this->statusCounts['queued'], ['count' => $this->statusCounts['queued']]) }}
            @can(\App\Enums\Permission::InvoicesRetry->value)
                <x-slot:actions>
                    <x-ui.button size="sm" wire:click="createDrafts(true)" wire:confirm="{{ __('Create a draft in e-conomic for every queued hire now?') }}">{{ __('Create drafts now') }}</x-ui.button>
                </x-slot:actions>
            @endcan
        </x-ui.alert>
    @endif

    @php($hires = $this->hires)
    <x-ui.table :columns="10" :rows="$hires->total()" selectable select-all="selectAll" :label="__('Hires')" min-width="min-w-300" max-height="max-h-[calc(100vh-420px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Hire') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Source') }}</x-ui.table.th>
            <x-ui.table.th>
                <button type="button" wire:click="sortBy('pickup')" class="inline-flex items-center gap-1 uppercase hover:text-text">
                    {{ __('Pickup') }}
                    @if ($sort === 'pickup')<span aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>@endif
                </button>
            </x-ui.table.th>
            <x-ui.table.th>{{ __('Client') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Route') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Scope') }}</x-ui.table.th>
            <x-ui.table.th align="right">
                <button type="button" wire:click="sortBy('amount')" class="inline-flex items-center gap-1 uppercase hover:text-text">
                    {{ __('Amount') }}
                    @if ($sort === 'amount')<span aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>@endif
                </button>
            </x-ui.table.th>
            <x-ui.table.th align="right">{{ __('Blockers') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
        </x-slot:head>

        @foreach ($hires as $hire)
            @php($firstBlocker = $hire->openBlockers->sortBy(fn ($blocker) => $blocker->type->severity())->first())
            <x-ui.table.tr wire:key="hire-{{ $hire->id }}" selectable :value="$hire->ulid" model="selected" :label="__('Select :ref', ['ref' => $hire->external_ref])">
                <x-ui.table.td header>
                    <button type="button" wire:click="openHire('{{ $hire->ulid }}')" class="font-mono text-sm font-semibold text-text hover:text-accent">{{ $hire->external_ref }}</button>
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $hire->source->name }}</x-ui.table.td>
                <x-ui.table.td class="whitespace-nowrap tabular-nums"><x-ui.datetime :value="$hire->service_started_at" /></x-ui.table.td>
                <x-ui.table.td>{{ $hire->sourceClient->name }}</x-ui.table.td>
                <x-ui.table.td muted class="max-w-80 truncate" :title="\App\Support\RouteSummary::short($hire->locations)">{{ \App\Support\RouteSummary::short($hire->locations) }}</x-ui.table.td>
                <x-ui.table.td>
                    @if ($hire->trip_scope_resolved_at === null)
                        <span class="text-xs text-text-muted">{{ __('Pending') }}</span>
                    @else
                        <x-ui.scope-chip :scope="\App\Livewire\Pages\Hires::scopeChip($hire->trip_scope)" />
                    @endif
                </x-ui.table.td>
                <x-ui.table.td><x-ui.money :minor="$hire->amount_minor" :currency="$hire->currency" /></x-ui.table.td>
                <x-ui.table.td class="text-right">
                    <x-ui.badge :count="$hire->open_blocker_count" variant="danger" />
                </x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.status-pill :status="\App\Livewire\Pages\Hires::statusTone($hire->status)">
                        {{ match (true) {
                            $hire->status === \App\Enums\ItemStatus::Blocked && $firstBlocker !== null => $firstBlocker->type->label(),
                            $hire->status === \App\Enums\ItemStatus::Queued && $this->draftsPaused => __('Queued (drafts paused)'),
                            default => $hire->status->label(),
                        } }}
                    </x-ui.status-pill>
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="truck" :title="__('No hires here')">
                {{ $activeFilter === \App\Enums\HireFilter::NeedsAttention ? __('Nothing needs attention right now.') : __('Try another status or filter.') }}
            </x-ui.empty-state>
        </x-slot:empty>
        <x-slot:footer>{{ __('Amounts in the hire\'s currency.') }}</x-slot:footer>
    </x-ui.table>

    {{ $hires->links() }}

    <x-ui.modal wire:model="showBulkExclude" :title="__('Exclude hires')">
        <form id="bulk-exclude-form" wire:submit="excludeSelected" class="flex flex-col gap-4">
            <p class="text-sm text-text-secondary">{{ trans_choice('Excluded hires are not invoiced. :count hire is selected.|Excluded hires are not invoiced. :count hires are selected.', count($selected), ['count' => count($selected)]) }}</p>
            <x-ui.field :label="__('Reason')" for="bulk-exclude-reason" name="bulkExcludeReason" required>
                <x-ui.textarea id="bulk-exclude-reason" name="bulkExcludeReason" wire:model="bulkExcludeReason" rows="3" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showBulkExclude', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="bulk-exclude-form" target="excludeSelected">{{ __('Exclude') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.bottom-sheet wire:model="showSheet" :title="$this->selectedRef ?? __('Hire')" name="hire-sheet">
        @if ($showSheet && $selectedHire !== '')
            <livewire:hires.hire-sheet :ulid="$selectedHire" :key="'sheet-'.$selectedHire" />
        @endif
    </x-ui.bottom-sheet>

    @canany([\App\Enums\Permission::CustomersLink->value, \App\Enums\Permission::CustomersCreate->value])
        <livewire:clients.customer-linker />
    @endcanany
</div>
