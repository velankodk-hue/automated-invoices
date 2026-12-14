<div class="flex flex-col gap-5">
    <x-ui.tabs :label="__('Addresses')" class="-mt-1">
        @foreach ($sections as $key => $label)
            <x-ui.tabs.tab
                wire:key="addresses-section-{{ $key }}"
                wire:click="$set('section', '{{ $key }}')"
                :active="$section === $key"
                controls="addresses-panel"
            >{{ __($label) }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div id="addresses-panel" role="tabpanel">
        @switch ($section)
            @case('unresolved')
                <livewire:settings.unresolved-addresses wire:key="addresses-unresolved" />
                @break
            @case('aliases')
                <livewire:settings.place-aliases wire:key="addresses-aliases" />
                @break
            @case('cities')
                <livewire:settings.city-countries wire:key="addresses-cities" />
                @break
            @case('postcodes')
                <livewire:settings.danish-postcodes wire:key="addresses-postcodes" />
                @break
            @default
                <livewire:settings.address-countries wire:key="addresses-countries" />
        @endswitch
    </div>
</div>
