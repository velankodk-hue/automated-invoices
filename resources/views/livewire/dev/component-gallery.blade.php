{{-- Developer gallery: every x-ui component in every variant and state. Local environment only. --}}
@php
    $section = 'flex flex-col gap-4 rounded-card border border-border bg-surface p-6';
    $row = 'flex flex-wrap items-center gap-3';
@endphp

<div class="contents">
    <x-ui.page-header
        title="Component gallery"
        subtitle="Every x-ui component in every variant and state. Only registered locally."
        search="Search the gallery"
        search-placeholder="⌘K focuses this box"
        search-model="search"
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" icon="arrow-path">Re-check all</x-ui.button>
            <x-ui.button icon="plus">Record payment link</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.tabs label="Gallery sections">
        @foreach (['overview' => 'Overview', 'forms' => 'Forms', 'data' => 'Data', 'overlays' => 'Overlays & feedback'] as $key => $label)
            <x-ui.tabs.tab
                wire:key="gallery-tab-{{ $key }}"
                wire:click="$set('tab', '{{ $key }}')"
                :active="$tab === $key"
                :count="$key === 'data' ? count($rows) : null"
            >{{ $label }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    @if ($tab === 'overview')
        <section class="{{ $section }}">
            <x-ui.section-heading>Buttons</x-ui.section-heading>
            <div class="{{ $row }}">
                <x-ui.button>Primary</x-ui.button>
                <x-ui.button variant="secondary">Secondary</x-ui.button>
                <x-ui.button variant="ghost">Ghost</x-ui.button>
                <x-ui.button variant="danger">Danger</x-ui.button>
                <x-ui.button icon="link">With icon</x-ui.button>
                <x-ui.button disabled>Disabled</x-ui.button>
                <x-ui.button wire:click="slowAction">Loading (click me)</x-ui.button>
                <x-ui.button variant="secondary" wire:click="slowAction" icon="arrow-path">Secondary loading</x-ui.button>
                <x-ui.button href="#">Link button</x-ui.button>
            </div>
            <div class="{{ $row }}">
                <x-ui.button size="sm">Small primary</x-ui.button>
                <x-ui.button size="sm" variant="secondary">Small secondary</x-ui.button>
                <x-ui.button size="sm" variant="ghost">Small ghost</x-ui.button>
                <x-ui.button size="sm" variant="danger" icon="trash">Small danger</x-ui.button>
            </div>
            <div class="{{ $row }}">
                <x-ui.icon-button icon="arrow-path" label="Re-check" />
                <x-ui.icon-button icon="funnel" label="Filter" variant="ghost" />
                <x-ui.icon-button icon="x-mark" label="Close" size="sm" />
                <span class="rounded-control bg-ink p-1.5"><x-ui.icon-button icon="bars-3" label="Menu" variant="ink" /></span>
                <x-ui.dropdown align="start">
                    <x-slot:trigger>
                        <x-ui.button variant="secondary" icon="chevron-down" aria-haspopup="menu" x-bind:aria-expanded="open">Dropdown</x-ui.button>
                    </x-slot:trigger>
                    <x-ui.dropdown.item icon="arrow-path">Re-check</x-ui.dropdown.item>
                    <x-ui.dropdown.item icon="arrow-uturn-left">Retry failed</x-ui.dropdown.item>
                    <x-ui.dropdown.item icon="no-symbol" danger>Exclude</x-ui.dropdown.item>
                </x-ui.dropdown>
            </div>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Copy button</x-ui.section-heading>
            <p class="text-sm text-text-muted">Uses the clipboard API on https and falls back to selecting the text on plain http. Either way a toast confirms; if both fail the text stays selected.</p>
            <ul id="gallery-copy-codes" class="grid max-w-80 grid-cols-2 gap-x-6 gap-y-1 rounded-control bg-surface-muted p-3 font-mono text-sm text-text">
                <li>4F7K-29QX</li>
                <li>M3PZ-8D1T</li>
                <li>Q6WN-5R2H</li>
                <li>Z9CB-7L4V</li>
            </ul>
            <div class="{{ $row }}">
                <x-ui.copy-button target="gallery-copy-codes">Copy codes</x-ui.copy-button>
                <x-ui.copy-button target="gallery-copy-codes" variant="ghost" />
                <x-ui.copy-button target="gallery-copy-codes" size="md" variant="primary">Copy (md, primary)</x-ui.copy-button>
            </div>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Disabled state</x-ui.section-heading>
            <p class="text-sm text-text-muted">Hover any of these: the cursor shows not-allowed and nothing reacts.</p>
            <div class="{{ $row }}">
                <x-ui.button disabled>Primary</x-ui.button>
                <x-ui.button variant="secondary" disabled>Secondary</x-ui.button>
                <x-ui.button variant="ghost" disabled>Ghost</x-ui.button>
                <x-ui.button variant="danger" disabled>Danger</x-ui.button>
                <x-ui.icon-button icon="arrow-path" label="Re-check (disabled)" disabled />
                <x-ui.copy-button target="gallery-copy-codes" disabled>Copy codes</x-ui.copy-button>
                <x-ui.dropdown align="start">
                    <x-slot:trigger>
                        <x-ui.button variant="secondary" icon="chevron-down" aria-haspopup="menu" x-bind:aria-expanded="open">Menu with a disabled item</x-ui.button>
                    </x-slot:trigger>
                    <x-ui.dropdown.item icon="arrow-path">Re-check</x-ui.dropdown.item>
                    <x-ui.dropdown.item icon="paper-airplane" disabled>Send (disabled)</x-ui.dropdown.item>
                </x-ui.dropdown>
            </div>
            <div class="{{ $row }}">
                <x-ui.checkbox label="Disabled checkbox" disabled />
                <x-ui.checkbox label="Disabled, checked" disabled checked />
                <x-ui.toggle label="Disabled toggle" disabled />
            </div>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Pills, chips and badges</x-ui.section-heading>
            <div class="{{ $row }}">
                <x-ui.status-pill status="done">Draft created</x-ui.status-pill>
                <x-ui.status-pill status="attention">Client not linked</x-ui.status-pill>
                <x-ui.status-pill status="danger">Failed</x-ui.status-pill>
                <x-ui.status-pill status="queued">Queued</x-ui.status-pill>
                <x-ui.status-pill>Excluded</x-ui.status-pill>
                <x-ui.status-pill status="attention" size="md">Blocked · 1</x-ui.status-pill>
            </div>
            <div class="{{ $row }}">
                <x-ui.scope-chip scope="dk" />
                <x-ui.scope-chip scope="intl" />
                <x-ui.scope-chip scope="unknown" />
                <x-ui.badge :count="4" />
                <x-ui.badge :count="2" variant="danger" />
                <x-ui.badge :count="12" variant="neutral" />
                <span class="text-sm text-text-muted">(a badge with 0 renders nothing:</span><x-ui.badge :count="0" /><span class="text-sm text-text-muted">)</span>
            </div>
            <x-ui.filter-pills label="Status">
                <x-ui.filter-pill :count="6">All</x-ui.filter-pill>
                <x-ui.filter-pill selected attention :count="4">Needs attention</x-ui.filter-pill>
                <x-ui.filter-pill :count="1">Queued</x-ui.filter-pill>
                <x-ui.filter-pill :count="1">Draft created</x-ui.filter-pill>
                <x-ui.filter-pill :count="0">Failed</x-ui.filter-pill>
                <x-ui.filter-pill attention :count="0">Excluded</x-ui.filter-pill>
            </x-ui.filter-pills>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Blocker cards and banner</x-ui.section-heading>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
                <x-ui.blocker-card label="Client not linked" :count="2" hint="Link 1 client → unblocks 2" />
                <x-ui.blocker-card label="Payment link?" :count="1" hint="Answer Yes / No" />
                <x-ui.blocker-card label="Amount missing" :count="1" hint="Fix in CDS or exclude" />
                <x-ui.blocker-card label="Country unresolved" :count="0" hint="All routes resolved" />
            </div>
            <x-ui.blocker-banner title="Client not linked to an e-conomic customer">
                CDS client ELI has no customer number yet. No match found by name or email. Linking it also unblocks H1725.
                <x-slot:actions>
                    <x-ui.button variant="secondary">Link existing</x-ui.button>
                    <x-ui.button>Create customer</x-ui.button>
                </x-slot:actions>
            </x-ui.blocker-banner>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Route</x-ui.section-heading>
            <div class="grid gap-8 md:grid-cols-2">
                <x-ui.route :stops="[
                    ['address' => 'Hotel Kämp, Pohjoisesplanadi 29, 00100 Helsinki, Finland', 'country' => 'FI'],
                    ['address' => 'Keilaranta 13, 02150 Espoo, Finland', 'country' => 'FI'],
                ]" />
                <x-ui.route blocking :stops="[
                    ['address' => 'Borgergade 11, 1300 København K', 'country' => 'DK'],
                    ['address' => 'As directed', 'country' => null],
                    ['address' => 'Copenhagen Airport (CPH)', 'country' => 'DK'],
                ]" />
            </div>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Stat tiles, money and dates</x-ui.section-heading>
            <div class="grid grid-cols-[repeat(auto-fit,minmax(180px,1fr))] gap-3">
                <x-ui.stat-tile label="Blocked" :value="4" variant="attention" hint="2 can be fixed by you" />
                <x-ui.stat-tile label="Queued / processing" :value="1" variant="queued" />
                <x-ui.stat-tile label="Drafts created today" :value="12" variant="done" />
                <x-ui.stat-tile label="Failed" :value="0" variant="danger" />
                <x-ui.stat-tile label="Changed after draft" :value="0" />
            </div>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-base md:grid-cols-4">
                <dt class="text-text-muted">135,00</dt><dd><x-ui.money :minor="13500" currency="EUR" class="text-left" /></dd>
                <dt class="text-text-muted">With currency</dt><dd><x-ui.money :minor="123456" currency="EUR" with-currency class="text-left" /></dd>
                <dt class="text-text-muted">Negative DKK</dt><dd><x-ui.money :minor="-98765" currency="DKK" with-currency class="text-left" /></dd>
                <dt class="text-text-muted">Missing</dt><dd><x-ui.money :minor="null" class="text-left" /></dd>
                @foreach ($dstMoments as $moment)
                    <dt class="text-text-muted">{{ $moment->format('Y-m-d H:i') }} UTC</dt>
                    <dd><x-ui.datetime :value="$moment" /> · <x-ui.date :value="$moment" /></dd>
                @endforeach
                <dt class="text-text-muted">No date</dt><dd><x-ui.datetime :value="null" /></dd>
            </dl>
        </section>
    @endif

    @if ($tab === 'forms')
        <section class="{{ $section }}">
            <x-ui.section-heading>Form controls</x-ui.section-heading>
            <div class="grid gap-x-6 gap-y-4 md:grid-cols-2">
                <x-ui.field label="Text input" for="g-text" hint="A hint below the control.">
                    <x-ui.input id="g-text" wire:model="note" placeholder="Type something" />
                </x-ui.field>
                <x-ui.field label="With icon" for="g-icon">
                    <x-ui.input id="g-icon" icon="magnifying-glass" placeholder="Search" />
                </x-ui.field>
                <x-ui.field label="Select" for="g-select">
                    <x-ui.select id="g-select" placeholder="Choose a payment term" :options="['8' => 'Net 8 days', '14' => 'Net 14 days', '30' => 'Net 30 days']" />
                </x-ui.field>
                <x-ui.field label="Date (native)" for="g-date">
                    <x-ui.date-input id="g-date" />
                </x-ui.field>
                <x-ui.field label="Textarea" for="g-textarea" required>
                    <x-ui.textarea id="g-textarea" placeholder="Reason for excluding" />
                </x-ui.field>
                <x-ui.field label="Disabled" for="g-disabled">
                    <x-ui.input id="g-disabled" value="Read only value" disabled />
                </x-ui.field>
                <x-ui.field label="With an error" for="g-error" error="The customer number must be a number.">
                    <x-ui.input id="g-error" value="ABC" invalid />
                </x-ui.field>
                <x-ui.field label="e-conomic customer" for="g-blocking" blocking>
                    <x-ui.input id="g-blocking" value="Not linked" readonly />
                    <x-slot:explanation>No customer is linked, so no draft invoice can be created.</x-slot:explanation>
                </x-ui.field>
                <div class="flex flex-col gap-3">
                    <x-ui.checkbox label="Remember for this address" checked />
                    <x-ui.checkbox label="Unchecked" />
                    <x-ui.checkbox label="Invalid" invalid />
                </div>
                <div class="flex flex-col gap-3">
                    <x-ui.toggle label="Pays by payment link" description="Adds the 4% merchant charge line." wire:model.live="notify" />
                    <x-ui.toggle label="Disabled toggle" disabled />
                </div>
            </div>
        </section>
    @endif

    @if ($tab === 'data')
        <x-ui.toolbar search="Search the table" search-placeholder="⌘F focuses this box">
            <x-slot:primary>
                <x-ui.button icon="arrow-path" :disabled="$selected === []">Re-check {{ count($selected) ?: '' }}</x-ui.button>
            </x-slot:primary>
            <x-slot:more>
                <x-ui.dropdown.item icon="arrow-uturn-left">Retry failed</x-ui.dropdown.item>
                <x-ui.dropdown.item icon="no-symbol" danger>Exclude</x-ui.dropdown.item>
            </x-slot:more>
            <x-slot:filters>
                <x-ui.select class="w-44" :options="['' => 'All scopes', 'dk' => 'DK', 'intl' => 'Intl']" />
            </x-slot:filters>
            <x-slot:icons>
                <x-ui.icon-button icon="arrow-down-tray" label="Export" variant="ghost" />
                <x-ui.icon-button icon="adjustments-horizontal" label="Columns" variant="ghost" />
            </x-slot:icons>
        </x-ui.toolbar>

        <x-ui.table :columns="8" :rows="count($rows)" selectable select-all="selectAll" label="Hires (sample)" max-height="max-h-[520px]">
            <x-slot:head>
                <x-ui.table.th sortable :direction="$sortDirection" wire:click="toggleSort">Hire</x-ui.table.th>
                <x-ui.table.th>Client</x-ui.table.th>
                <x-ui.table.th>Pickup</x-ui.table.th>
                <x-ui.table.th>Route</x-ui.table.th>
                <x-ui.table.th sortable>Scope</x-ui.table.th>
                <x-ui.table.th align="right">Amount</x-ui.table.th>
                <x-ui.table.th>Status</x-ui.table.th>
            </x-slot:head>

            @foreach ($rows as $hire)
                <x-ui.table.tr wire:key="row-{{ $hire['ref'] }}" selectable :value="$hire['ref']" model="selected" :label="'Select '.$hire['ref']">
                    <x-ui.table.td header><a href="#" x-on:click.prevent="$wire.set('showSheet', true)" class="no-underline">{{ $hire['ref'] }}</a></x-ui.table.td>
                    <x-ui.table.td>{{ $hire['client'] }}</x-ui.table.td>
                    <x-ui.table.td muted><x-ui.datetime :value="$hire['pickup']" /></x-ui.table.td>
                    <x-ui.table.td muted>
                        {{ $hire['from'] }} → {{ $hire['to'] }}
                        @if ($hire['stops'] > 0)
                            <span class="text-text-muted">· {{ $hire['stops'] }} stops</span>
                        @endif
                    </x-ui.table.td>
                    <x-ui.table.td><x-ui.scope-chip :scope="$hire['scope']" /></x-ui.table.td>
                    <x-ui.table.td><x-ui.money :minor="$hire['minor']" currency="EUR" /></x-ui.table.td>
                    <x-ui.table.td><x-ui.status-pill :status="$hire['status']">{{ $hire['label'] }}</x-ui.status-pill></x-ui.table.td>
                </x-ui.table.tr>
            @endforeach

            <x-slot:footer>Amounts in EUR · last import from CDS today 06:00, 30 received, 0 rejected</x-slot:footer>
        </x-ui.table>

        <div class="grid gap-5 lg:grid-cols-2">
            <x-ui.table :columns="3" :rows="0" label="Empty table" max-height="max-h-64" min-width="min-w-0">
                <x-slot:head>
                    <x-ui.table.th>Draft no.</x-ui.table.th>
                    <x-ui.table.th>Customer</x-ui.table.th>
                    <x-ui.table.th align="right">Amount</x-ui.table.th>
                </x-slot:head>
                <x-slot:empty>
                    <x-ui.empty-state icon="document-text" title="No failed invoices">Everything that was queued reached e-conomic.</x-ui.empty-state>
                </x-slot:empty>
            </x-ui.table>

            <x-ui.table :columns="3" loading :skeleton-rows="5" label="Loading table" max-height="max-h-64" min-width="min-w-0">
                <x-slot:head>
                    <x-ui.table.th>Batch</x-ui.table.th>
                    <x-ui.table.th>Received</x-ui.table.th>
                    <x-ui.table.th align="right">Rejected</x-ui.table.th>
                </x-slot:head>
            </x-ui.table>
        </div>
    @endif

    @if ($tab === 'overlays')
        <section class="{{ $section }}">
            <x-ui.section-heading>Modal and bottom sheet</x-ui.section-heading>
            <div class="{{ $row }}">
                <x-ui.button variant="secondary" wire:click="$set('showModal', true)">Open modal</x-ui.button>
                <x-ui.button wire:click="$set('showSheet', true)">Open bottom sheet (H1723)</x-ui.button>
            </div>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Toasts (dispatched from Livewire)</x-ui.section-heading>
            <div class="{{ $row }}">
                <x-ui.button variant="secondary" wire:click="showToast('success')">Success</x-ui.button>
                <x-ui.button variant="secondary" wire:click="showToast('info')">Info</x-ui.button>
                <x-ui.button variant="secondary" wire:click="showToast('warning')">Warning</x-ui.button>
                <x-ui.button variant="secondary" wire:click="showToast('danger')">Danger</x-ui.button>
            </div>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Alerts</x-ui.section-heading>
            <x-ui.alert title="Import running">CDS is sending today's hires. This page updates when it is done.</x-ui.alert>
            <x-ui.alert variant="warning" title="2 hires changed after their draft was created">Check the drafts in e-conomic before booking them.</x-ui.alert>
            <x-ui.alert variant="danger" title="No import in 26 hours">
                The scheduled CDS import has not run since yesterday 06:00.
                <x-slot:actions><x-ui.button size="sm" variant="secondary">Open imports</x-ui.button></x-slot:actions>
            </x-ui.alert>
            <x-ui.alert variant="success">Connection to e-conomic works.</x-ui.alert>
        </section>

        <section class="{{ $section }}">
            <x-ui.section-heading>Empty state</x-ui.section-heading>
            <x-ui.empty-state icon="check-circle" title="Nothing needs attention">
                Every hire from the last import is either queued or already a draft invoice.
                <x-slot:action><x-ui.button variant="secondary">Show all hires</x-ui.button></x-slot:action>
            </x-ui.empty-state>
        </section>
    @endif

    <x-ui.modal wire:model="showModal" title="Exclude hire H1720">
        <div class="flex flex-col gap-4">
            <p class="text-base text-text-secondary">Excluded hires never become invoices. You can include it again later.</p>
            <x-ui.field label="Reason" for="g-modal-reason" required>
                <x-ui.textarea id="g-modal-reason" wire:model="note" placeholder="Why is this hire not invoiced?" />
            </x-ui.field>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showModal', false)">Cancel</x-ui.button>
            <x-ui.button variant="danger" wire:click="$set('showModal', false)">Exclude hire</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.bottom-sheet wire:model="showSheet" title="H1723">
        <x-slot:meta>
            <x-ui.status-pill status="attention" size="md">Blocked · 1</x-ui.status-pill>
            <span class="text-text-secondary">Elite Car and Limo Service · Transfer · 01.12.26 10:05 (Helsinki)</span>
            <span class="font-display text-xl font-semibold tabular-nums">135,00 EUR</span>
        </x-slot:meta>
        <x-slot:actions>
            <x-ui.button variant="secondary">Exclude</x-ui.button>
        </x-slot:actions>
        <x-slot:banner>
            <x-ui.blocker-banner title="Client not linked to an e-conomic customer">
                CDS client ELI has no customer number yet. No match found by name or email. Linking it also unblocks H1725.
                <x-slot:actions>
                    <x-ui.button variant="secondary">Link existing</x-ui.button>
                    <x-ui.button>Create customer</x-ui.button>
                </x-slot:actions>
            </x-ui.blocker-banner>
        </x-slot:banner>
        <x-slot:tabs>
            <x-ui.tabs label="Hire details" inset>
                @foreach (['overview' => 'Overview', 'client' => 'Client', 'chauffeur' => 'Chauffeur & partner', 'pricing' => 'Pricing', 'history' => 'History'] as $key => $label)
                    <x-ui.tabs.tab wire:key="sheet-tab-{{ $key }}" wire:click="$set('sheetTab', '{{ $key }}')" :active="$sheetTab === $key" :count="$key === 'history' ? 3 : null">{{ $label }}</x-ui.tabs.tab>
                @endforeach
            </x-ui.tabs>
        </x-slot:tabs>

        @if ($sheetTab === 'overview')
            <div class="flex flex-wrap gap-7">
                <div class="flex min-w-0 flex-[1_1_420px] flex-col gap-5">
                    <div>
                        <x-ui.section-heading class="mb-3">Route</x-ui.section-heading>
                        <x-ui.route :stops="[
                            ['address' => 'Hotel Kämp, Pohjoisesplanadi 29, 00100 Helsinki, Finland', 'country' => 'FI'],
                            ['address' => 'Keilaranta 13, 02150 Espoo, Finland', 'country' => 'FI'],
                        ]" />
                        <p class="mt-2.5 text-sm text-text-muted">Scope: international → product 1002</p>
                    </div>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3.5">
                        <div><dt class="text-xs text-text-muted">Booking</dt><dd>B1237</dd></div>
                        <div><dt class="text-xs text-text-muted">Status in CDS</dt><dd>Hire Complete</dd></div>
                        <div><dt class="text-xs text-text-muted">Vehicle</dt><dd>Business Sedan</dd></div>
                        <div><dt class="text-xs text-text-muted">Partner</dt><dd>Point2Point Transfer LLC</dd></div>
                        <x-ui.field label="e-conomic customer" for="g-sheet-customer" blocking>
                            <x-ui.input id="g-sheet-customer" value="Not linked" readonly class="text-danger" />
                            <x-slot:explanation>Link or create the customer to unblock this hire.</x-slot:explanation>
                        </x-ui.field>
                        <div><dt class="text-xs text-text-muted">Payment link</dt><dd>Not asked for this client</dd></div>
                    </dl>
                </div>

                <x-ui.card muted class="flex min-w-0 flex-[1_1_420px] flex-col gap-3">
                    <div class="flex items-baseline justify-between">
                        <h3 class="font-display text-lg font-semibold">Invoice preview</h3>
                        <span class="text-xs text-text-muted">Draft · EUR · Net 8 days · VAT 0%</span>
                    </div>
                    <x-ui.table :columns="3" label="Invoice lines" max-height="max-h-none" min-width="min-w-0">
                        <x-slot:head>
                            <x-ui.table.th>Product</x-ui.table.th>
                            <x-ui.table.th>Text</x-ui.table.th>
                            <x-ui.table.th align="right">Amount</x-ui.table.th>
                        </x-slot:head>
                        <x-ui.table.tr>
                            <x-ui.table.td>1002</x-ui.table.td>
                            <x-ui.table.td class="text-sm">01-12-2026 10:05 Hotel Kämp → Keilaranta 13, Espoo · Business Sedan · H1723</x-ui.table.td>
                            <x-ui.table.td><x-ui.money :minor="13500" currency="EUR" /></x-ui.table.td>
                        </x-ui.table.tr>
                        <x-ui.table.tr class="font-semibold">
                            <x-ui.table.td header>Total</x-ui.table.td>
                            <x-ui.table.td></x-ui.table.td>
                            <x-ui.table.td><x-ui.money :minor="13500" currency="EUR" with-currency /></x-ui.table.td>
                        </x-ui.table.tr>
                    </x-ui.table>
                    <p class="text-sm text-text-muted">Created in e-conomic automatically once the blocker above is fixed.</p>
                </x-ui.card>
            </div>
        @else
            <x-ui.empty-state icon="clock" title="Sub-tab: {{ $sheetTab }}">Each sub-tab keeps its own content; the sheet body scrolls inside 85vh.</x-ui.empty-state>
            @for ($i = 0; $i < 12; $i++)
                <p class="border-b border-border py-3 text-base text-text-secondary">History entry {{ $i + 1 }} to show the inner scroll.</p>
            @endfor
        @endif
    </x-ui.bottom-sheet>
</div>
