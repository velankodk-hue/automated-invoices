<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center gap-3">
        <x-ui.search :label="__('Search unresolved addresses')" :placeholder="__('Address')" model="search" id="unresolved-search" />
    </div>

    @php($addresses = $this->addresses)
    <x-ui.table :columns="3" :rows="$addresses->count()" :label="__('Unresolved addresses')" min-width="min-w-200" max-height="max-h-[calc(100vh-380px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Address') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Hires') }}</x-ui.table.th>
            <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
        </x-slot:head>

        @foreach ($addresses as $row)
            <x-ui.table.tr wire:key="unresolved-{{ $row->address_hash }}">
                <x-ui.table.td header><span class="block max-w-160 truncate" title="{{ $row->address }}">{{ $row->address }}</span></x-ui.table.td>
                <x-ui.table.td muted class="tabular-nums">{{ $row->getAttribute('hires') }}</x-ui.table.td>
                <x-ui.table.td class="text-right">
                    <x-ui.button variant="secondary" size="sm" icon="map-pin" wire:click="openSetCountry('{{ $row->address_hash }}')">{{ __('Set country') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="check-circle" :title="__('Every address has a country')">{{ __('Addresses no rule can place show up here.') }}</x-ui.empty-state>
        </x-slot:empty>

        <x-slot:footer>{{ __('Set a country once and every hire using the address is checked again.') }}</x-slot:footer>
    </x-ui.table>

    {{ $addresses->links() }}

    @include('livewire.settings.partials.set-country-modal')
</div>
