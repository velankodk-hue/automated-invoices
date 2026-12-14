<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <x-ui.search :label="__('Search addresses')" :placeholder="__('Address or country code')" model="search" id="country-search" />

        <x-ui.filter-pills :label="__('Source')">
            <x-ui.filter-pill wire:key="country-source-all" wire:click="$set('sourceFilter', '')" :selected="$sourceFilter === ''">{{ __('All') }}</x-ui.filter-pill>
            @foreach ($sources as $key => $label)
                <x-ui.filter-pill wire:key="country-source-{{ $key }}" wire:click="$set('sourceFilter', '{{ $key }}')" :selected="$sourceFilter === $key">{{ $label }}</x-ui.filter-pill>
            @endforeach
        </x-ui.filter-pills>

        <x-ui.checkbox id="country-in-open-hires" name="inOpenHires" wire:model.live="inOpenHires" :label="__('Only addresses in open hires')" />
    </div>

    @php($entries = $this->entries)
    <x-ui.table :columns="7" :rows="$entries->count()" :label="__('Country cache')" min-width="min-w-240" max-height="max-h-[calc(100vh-380px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Address') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Country') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('How') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Confidence') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Resolved by') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Updated') }}</x-ui.table.th>
            <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
        </x-slot:head>

        @foreach ($entries as $entry)
            <x-ui.table.tr wire:key="country-{{ $entry->id }}">
                <x-ui.table.td header><span class="block max-w-120 truncate" title="{{ $entry->normalized_address }}">{{ $entry->normalized_address }}</span></x-ui.table.td>
                <x-ui.table.td>{{ \App\Support\CountryOptions::label($entry->country_code) }}</x-ui.table.td>
                <x-ui.table.td muted>
                    {{ $entry->method?->label() ?? $entry->source->label() }}
                    @if ($entry->evidence)
                        <span class="text-xs text-text-muted">· {{ $entry->evidence }}</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td muted class="tabular-nums">{{ $entry->confidence }}</x-ui.table.td>
                <x-ui.table.td muted>{{ $entry->resolver?->name ?? __('Rules') }}</x-ui.table.td>
                <x-ui.table.td muted><x-ui.datetime :value="$entry->updated_at" /></x-ui.table.td>
                <x-ui.table.td class="text-right">
                    <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="openSetCountry('{{ $entry->address_hash }}')">{{ __('Change') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="map-pin" :title="__('No addresses match')">{{ __('Addresses appear here once a hire using them has been checked.') }}</x-ui.empty-state>
        </x-slot:empty>

        <x-slot:footer>{{ __('A country chosen by hand always wins over the rules.') }}</x-slot:footer>
    </x-ui.table>

    {{ $entries->links() }}

    @include('livewire.settings.partials.set-country-modal')
</div>
