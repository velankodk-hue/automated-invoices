{{-- The "Set country" dialog of the SetsAddressCountry trait. --}}
<x-ui.modal wire:model="showSetCountry" :title="__('Set the country')">
    <form id="set-country-form" wire:submit="saveCountry" class="flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <span class="text-sm font-semibold text-text">{{ __('Address') }}</span>
            <p class="text-sm break-words text-text-secondary">{{ $countryAddress }}</p>
        </div>
        <x-ui.field :label="__('Country')" for="set-country-code" name="country_code" :hint="__('Remembered for this address: every hire that uses it is checked again.')" required>
            <x-ui.select id="set-country-code" name="country_code" wire:model="countryCode" :options="\App\Support\CountryOptions::all()" :placeholder="__('Choose a country')" required />
        </x-ui.field>
        @error('address')
            <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
        @enderror
    </form>
    <x-slot:footer>
        <x-ui.button variant="secondary" wire:click="$set('showSetCountry', false)">{{ __('Cancel') }}</x-ui.button>
        <x-ui.button type="submit" form="set-country-form" target="saveCountry">{{ __('Save') }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
