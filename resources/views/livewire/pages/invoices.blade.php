<div class="contents">
    <x-ui.page-header
        :title="__('Invoices')"
        :subtitle="__('Draft invoices created in e-conomic, and the ones that need a person.')"
        :search="__('Search invoices')"
        :search-placeholder="__('Hire ref, draft no. or customer')"
        search-model="search"
    />

    @php($counts = $this->counts)
    <x-ui.tabs :label="__('Invoices')">
        @foreach ($tabs as $key => $label)
            <x-ui.tabs.tab
                wire:key="tab-{{ $key }}"
                wire:click="setTab('{{ $key }}')"
                :active="$tab === $key"
                :count="$counts[$key]"
                :attention="$key !== 'draft'"
                controls="invoices-panel"
            >{{ $label }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div class="flex flex-wrap items-end gap-3">
        <div class="w-40">
            <x-ui.field :label="__('Invoice date from')" for="invoice-from" name="from">
                <x-ui.date-input id="invoice-from" name="from" wire:model.live="from" />
            </x-ui.field>
        </div>
        <div class="w-40">
            <x-ui.field :label="__('to')" for="invoice-to" name="to">
                <x-ui.date-input id="invoice-to" name="to" wire:model.live="to" />
            </x-ui.field>
        </div>
        @if (count($this->currencies) > 1)
            <div class="w-32">
                <x-ui.field :label="__('Currency')" for="invoice-currency" name="currency">
                    <x-ui.select id="invoice-currency" name="currency" wire:model.live="currency" :options="array_combine($this->currencies, $this->currencies)" :placeholder="__('All')" />
                </x-ui.field>
            </div>
        @endif
        @if ($search !== '' || $currency !== '' || $from !== '' || $to !== '')
            <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</x-ui.button>
        @endif

        @if ($tab === 'failed')
            @can(\App\Enums\Permission::InvoicesRetry->value)
                <div class="ml-auto flex items-center gap-2" role="toolbar" aria-label="{{ __('Bulk actions') }}">
                    <span class="text-sm text-text-secondary">{{ trans_choice(':count selected|:count selected', count($selected), ['count' => count($selected)]) }}</span>
                    <x-ui.button size="sm" icon="arrow-path" wire:click="retrySelected" :disabled="$selected === []">{{ __('Retry') }}</x-ui.button>
                </div>
            @endcan
        @endif
    </div>

    @php($invoices = $this->invoices)
    @php($selectable = $tab === 'failed' && \Illuminate\Support\Facades\Gate::allows(\App\Enums\Permission::InvoicesRetry->value))
    <div id="invoices-panel" role="tabpanel">
        <x-ui.table :columns="$selectable ? 9 : 8" :rows="$invoices->total()" :selectable="$selectable" :select-all="$selectable ? 'selectAll' : null" :label="__('Invoices')" min-width="min-w-250">
            <x-slot:head>
                <x-ui.table.th>{{ __('Draft no.') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Hire ref') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Customer') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Invoice date') }}</x-ui.table.th>
                <x-ui.table.th align="right">{{ __('Amount') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Currency') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Created') }}</x-ui.table.th>
            </x-slot:head>

            @foreach ($invoices as $invoice)
                <x-ui.table.tr wire:key="invoice-{{ $invoice->id }}" :selectable="$selectable" :value="$invoice->ulid" model="selected" :label="__('Select :ref', ['ref' => $invoice->reference])">
                    <x-ui.table.td header>
                        <button type="button" wire:click="openInvoice('{{ $invoice->ulid }}')" class="font-mono text-sm font-semibold text-text tabular-nums hover:text-accent">{{ $invoice->economic_draft_number ?? \App\Support\Format::EMPTY }}</button>
                    </x-ui.table.td>
                    <x-ui.table.td>
                        <button type="button" wire:click="openInvoice('{{ $invoice->ulid }}')" class="font-mono text-sm hover:text-accent">{{ $invoice->reference }}</button>
                    </x-ui.table.td>
                    <x-ui.table.td>
                        <span class="font-mono tabular-nums text-text-muted">{{ $invoice->economic_customer_number }}</span> · {{ $invoice->recipient_name }}
                    </x-ui.table.td>
                    <x-ui.table.td muted>{{ $invoice->invoice_date->format('d.m.y') }}</x-ui.table.td>
                    <x-ui.table.td><x-ui.money :minor="$invoice->economic_draft_number !== null ? $invoice->net_minor : $invoice->expected_net_minor" :currency="$invoice->currency" /></x-ui.table.td>
                    <x-ui.table.td muted>{{ $invoice->currency }}</x-ui.table.td>
                    <x-ui.table.td>
                        <span class="flex flex-wrap gap-1">
                            <x-ui.status-pill :status="\App\Livewire\Pages\Invoices::statusTone($invoice->status)">{{ $invoice->status->label() }}</x-ui.status-pill>
                            @if ($invoice->billableItem->changed_after_draft_at)<x-ui.status-pill status="attention">{{ __('Changed after draft') }}</x-ui.status-pill>@endif
                            @if ($invoice->total_mismatch_at)<x-ui.status-pill status="attention">{{ __('Total mismatch') }}</x-ui.status-pill>@endif
                            @if ($invoice->vat_unexpected_at)<x-ui.status-pill status="attention">{{ __('Unexpected VAT') }}</x-ui.status-pill>@endif
                        </span>
                    </x-ui.table.td>
                    <x-ui.table.td muted><x-ui.datetime :value="$invoice->created_at" /></x-ui.table.td>
                </x-ui.table.tr>
            @endforeach

            <x-slot:empty>
                <x-ui.empty-state icon="document-text" :title="__('No invoices here')">{{ __('Drafts appear when queued hires are sent to e-conomic.') }}</x-ui.empty-state>
            </x-slot:empty>
        </x-ui.table>
    </div>

    {{ $invoices->links() }}

    <x-ui.bottom-sheet wire:model="showSheet" :title="$this->selectedRef ?? __('Invoice')" name="invoice-sheet">
        @if ($showSheet && $selectedInvoice !== '')
            <livewire:invoices.invoice-sheet :ulid="$selectedInvoice" :key="'invoice-sheet-'.$selectedInvoice" />
        @endif
    </x-ui.bottom-sheet>
</div>
