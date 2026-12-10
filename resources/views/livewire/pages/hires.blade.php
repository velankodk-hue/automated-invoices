<div class="contents">
    <x-ui.page-header
        :title="__('Hires')"
        :subtitle="__('Completed work from CDS. Anything without blockers becomes a draft invoice in e-conomic.')"
        :search="__('Search hires')"
        :search-placeholder="__('Hire ref, booking or client')"
        search-model="search"
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" disabled>{{ __('Re-check all') }}</x-ui.button>
            <x-ui.button disabled>{{ __('Record payment link') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.filter-pills :label="__('Status')">
        @foreach ($filters as $filter)
            <x-ui.filter-pill
                wire:key="status-{{ $filter->value }}"
                wire:click="setStatus('{{ $filter->value }}')"
                :selected="$activeFilter === $filter"
                :count="0"
                :attention="$filter->highlightsCount()"
            >{{ $filter->label() }}</x-ui.filter-pill>
        @endforeach
    </x-ui.filter-pills>

    <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
        <x-ui.blocker-card :label="__('Client not linked')" :count="0" :hint="__('All clients linked')" />
        <x-ui.blocker-card :label="__('Payment link?')" :count="0" :hint="__('Nothing to answer')" />
        <x-ui.blocker-card :label="__('Amount missing')" :count="0" :hint="__('All amounts present')" />
        <x-ui.blocker-card :label="__('Country unresolved')" :count="0" :hint="__('All routes resolved')" />
    </div>

    <x-ui.table :columns="8" :rows="0" selectable :label="__('Hires')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Hire') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Client') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Pickup') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Route') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Scope') }}</x-ui.table.th>
            <x-ui.table.th align="right">{{ __('Amount') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
        </x-slot:head>
        <x-slot:empty>
            <x-ui.empty-state icon="truck" :title="__('Coming soon')">
                {{ __('Hires arrive once the CDS import is built in phase :phase.', ['phase' => 5]) }}
            </x-ui.empty-state>
        </x-slot:empty>
    </x-ui.table>
</div>
