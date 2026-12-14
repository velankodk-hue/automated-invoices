<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            @if ($this->sources->count() > 1)
                <div class="w-48">
                    <x-ui.select id="city-source" name="sourceKey" wire:model.live="sourceKey" :options="$this->sources->pluck('name', 'key')->all()" :aria-label="__('Source')" />
                </div>
            @endif
            <x-ui.search :label="__('Search cities')" :placeholder="__('City or country code')" model="search" id="city-search" />
        </div>
        <x-ui.button icon="plus" wire:click="create">{{ __('Add city') }}</x-ui.button>
    </div>

    @php($cities = $this->cities)
    <x-ui.table :columns="3" :rows="$cities->count()" :label="__('Cities')" min-width="min-w-160" max-height="max-h-[calc(100vh-380px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('City') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Country') }}</x-ui.table.th>
            <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
        </x-slot:head>

        @foreach ($cities as $city)
            <x-ui.table.tr wire:key="city-{{ $city->id }}">
                <x-ui.table.td header>{{ $city->city_normalized }}</x-ui.table.td>
                <x-ui.table.td>{{ \App\Support\CountryOptions::label($city->country_code) }}</x-ui.table.td>
                <x-ui.table.td class="text-right">
                    <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $city->id }})">{{ __('Edit') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="building-office-2" :title="__('No cities match')">{{ __('Try another search, or add a city.') }}</x-ui.empty-state>
        </x-slot:empty>

        <x-slot:footer>{{ __('Used only when none of a hire\'s addresses has a country.') }}</x-slot:footer>
    </x-ui.table>

    {{ $cities->links() }}

    <x-ui.modal wire:model="showEdit" :title="$cityId === null ? __('Add city') : __('Edit city')">
        <form id="city-form" wire:submit="save" class="flex flex-col gap-4">
            <x-ui.field :label="__('City')" for="city-name" name="city" :hint="__('As the source names it, e.g. Copenhagen.')" required>
                <x-ui.input id="city-name" name="city" wire:model="cityName" maxlength="128" autocomplete="off" required />
            </x-ui.field>
            <x-ui.field :label="__('Country')" for="city-country" name="country_code" required>
                <x-ui.select id="city-country" name="country_code" wire:model="cityCountry" :options="\App\Support\CountryOptions::all()" :placeholder="__('Choose a country')" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showEdit', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="city-form" target="save">{{ __('Save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
