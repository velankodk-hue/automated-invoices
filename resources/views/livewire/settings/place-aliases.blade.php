<div class="flex flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <x-ui.search :label="__('Search aliases')" :placeholder="__('Alias, country code or note')" model="search" id="alias-search" />
        <x-ui.button icon="plus" wire:click="create">{{ __('Add alias') }}</x-ui.button>
    </div>

    @php($aliases = $this->aliases)
    <x-ui.table :columns="4" :rows="$aliases->count()" :label="__('Aliases')" min-width="min-w-200" max-height="max-h-[calc(100vh-420px)]">
        <x-slot:head>
            <x-ui.table.th>{{ __('Alias') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Country') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Note') }}</x-ui.table.th>
            <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
        </x-slot:head>

        @foreach ($aliases as $alias)
            <x-ui.table.tr wire:key="alias-{{ $alias->id }}">
                <x-ui.table.td header class="font-mono text-xs">{{ $alias->alias_normalized }}</x-ui.table.td>
                <x-ui.table.td>{{ \App\Support\CountryOptions::label($alias->country_code) }}</x-ui.table.td>
                <x-ui.table.td muted>{{ $alias->note ?? \App\Support\Format::EMPTY }}</x-ui.table.td>
                <x-ui.table.td class="text-right whitespace-nowrap">
                    <x-ui.button variant="ghost" size="sm" icon="pencil-square" wire:click="edit({{ $alias->id }})">{{ __('Edit') }}</x-ui.button>
                    <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="setActive({{ $alias->id }}, false)">{{ __('Delete') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="map-pin" :title="__('No aliases match')">{{ __('Try another search, or add an alias.') }}</x-ui.empty-state>
        </x-slot:empty>

        <x-slot:footer>{{ __('Three-letter airport codes count only in capitals or in brackets, e.g. (HEL).') }}</x-slot:footer>
    </x-ui.table>

    {{ $aliases->links() }}

    @if ($this->inactive->isNotEmpty())
        <div class="flex flex-col gap-2">
            <x-ui.section-heading>{{ __('Switched off') }}</x-ui.section-heading>
            <p class="text-sm text-text-muted">{{ __('Ignored when finding countries. The seeder never switches them on again.') }}</p>
            <x-ui.table :columns="3" :label="__('Switched-off aliases')" min-width="min-w-160" max-height="max-h-72">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Alias') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Country') }}</x-ui.table.th>
                    <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>

                @foreach ($this->inactive as $alias)
                    <x-ui.table.tr wire:key="inactive-alias-{{ $alias->id }}">
                        <x-ui.table.td muted class="font-mono text-xs">{{ $alias->alias_normalized }}</x-ui.table.td>
                        <x-ui.table.td muted>{{ \App\Support\CountryOptions::label($alias->country_code) }}</x-ui.table.td>
                        <x-ui.table.td class="text-right">
                            <x-ui.button variant="ghost" size="sm" icon="arrow-uturn-left" wire:click="setActive({{ $alias->id }}, true)">{{ __('Switch on') }}</x-ui.button>
                        </x-ui.table.td>
                    </x-ui.table.tr>
                @endforeach

                <x-slot:empty>{{ __('None.') }}</x-slot:empty>
            </x-ui.table>
        </div>
    @endif

    <x-ui.modal wire:model="showEdit" :title="$aliasId === null ? __('Add alias') : __('Edit alias')">
        <form id="alias-form" wire:submit="save" class="flex flex-col gap-4">
            <x-ui.field :label="__('Alias')" for="alias-name" name="alias" :hint="__('A place name as it appears in addresses, e.g. an airport or a city. Case and accents don\'t matter.')" required>
                <x-ui.input id="alias-name" name="alias" wire:model="aliasName" maxlength="128" autocomplete="off" required />
            </x-ui.field>
            <x-ui.field :label="__('Country')" for="alias-country" name="country_code" required>
                <x-ui.select id="alias-country" name="country_code" wire:model="aliasCountry" :options="\App\Support\CountryOptions::all()" :placeholder="__('Choose a country')" required />
            </x-ui.field>
            <x-ui.field :label="__('Note')" for="alias-note" name="note">
                <x-ui.input id="alias-note" name="note" wire:model="aliasNote" maxlength="255" autocomplete="off" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showEdit', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="alias-form" target="save">{{ __('Save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
