<div>
    @php($client = $this->client)

    <x-ui.modal wire:model="showLink" :title="__('Link to an e-conomic customer')" width="max-w-2xl">
        @if ($client)
            <div class="flex flex-col gap-5" data-link-client="{{ $client->external_code }}">
                <p class="text-sm text-text-secondary">
                    {{ $client->name }} <span class="font-mono text-xs text-text-muted">{{ $client->external_code }}</span>
                    @if ($client->email)<span class="text-text-muted">· {{ $client->email }}</span>@endif
                </p>

                @error('customer')
                    <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
                @enderror

                @php($candidates = $client->candidates())
                <section class="flex flex-col gap-2" aria-label="{{ __('Suggested customers') }}">
                    <x-ui.section-heading as="h4">{{ __('Suggested') }}</x-ui.section-heading>
                    @forelse ($candidates as $candidate)
                        @include('livewire.clients.partials.customer-row', ['customer' => $candidate->toArray(), 'exact' => $candidate->exact, 'matchedOn' => $candidate->matchedOn])
                    @empty
                        <p class="text-sm text-text-muted">{{ $client->candidates_checked_at ? __('The lookup found no customer with this name or email.') : __('No lookup has run for this client yet.') }}</p>
                    @endforelse
                </section>

                <section class="flex flex-col gap-2" aria-label="{{ __('Search e-conomic') }}">
                    <x-ui.section-heading as="h4">{{ __('Search e-conomic') }}</x-ui.section-heading>
                    <form wire:submit="searchCustomers" class="flex items-end gap-2">
                        <div class="flex-1">
                            <x-ui.field :label="__('Customer number, name or email')" for="customer-search" name="search">
                                <x-ui.input id="customer-search" name="search" wire:model="search" :invalid="$errors->has('search')" autocomplete="off" />
                            </x-ui.field>
                        </div>
                        <x-ui.button type="submit" variant="secondary" target="searchCustomers">{{ __('Search') }}</x-ui.button>
                    </form>
                    @if ($searched)
                        @forelse ($results as $result)
                            @include('livewire.clients.partials.customer-row', ['customer' => $result, 'exact' => false, 'matchedOn' => []])
                        @empty
                            <p class="text-sm text-text-muted">{{ __('No customer found.') }}</p>
                        @endforelse
                    @endif
                </section>
            </div>
        @endif
        <x-slot:footer>
            @can(\App\Enums\Permission::CustomersCreate->value)
                @if ($client)
                    <x-ui.button variant="ghost" wire:click="openCreate({{ $client->id }})">{{ __('Create a new customer instead') }}</x-ui.button>
                @endif
            @endcan
            <x-ui.button variant="secondary" wire:click="$set('showLink', false)">{{ __('Close') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showCreate" :title="__('Create an e-conomic customer')" width="max-w-xl">
        @if ($client)
            <form id="create-customer-form" wire:submit="create" class="flex flex-col gap-4" data-create-client="{{ $client->external_code }}">
                @error('customer')
                    <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
                @enderror
                <x-ui.field :label="__('Name')" for="create-customer-name" name="name" required>
                    <x-ui.input id="create-customer-name" name="name" wire:model="name" :invalid="$errors->has('name')" required />
                </x-ui.field>
                <x-ui.field :label="__('Email')" for="create-customer-email" name="email">
                    <x-ui.input id="create-customer-email" name="email" type="email" wire:model="email" :invalid="$errors->has('email')" />
                </x-ui.field>
                @if ($client->phone)
                    <p class="text-sm text-text-muted">{{ __('Phone in CDS: :phone', ['phone' => $client->phone]) }}</p>
                @endif
                <x-ui.field :label="__('VAT zone')" for="create-customer-vat-zone" name="vat_zone_number" :hint="$this->vatZoneHint()" required>
                    <x-ui.select id="create-customer-vat-zone" name="vat_zone_number" wire:model="vatZone" :options="$vatZones" :placeholder="__('Choose…')" :invalid="$errors->has('vat_zone_number')" required />
                </x-ui.field>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold text-text">{{ __('Customer number') }}</legend>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" id="create-number-assign" name="numberMode" value="{{ \App\Actions\Customers\CreateEconomicCustomer::NUMBER_ASSIGN }}" wire:model.live="numberMode" class="text-accent" /> {{ __('Let e-conomic assign the next number') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" id="create-number-typed" name="numberMode" value="{{ \App\Actions\Customers\CreateEconomicCustomer::NUMBER_TYPED }}" wire:model.live="numberMode" class="text-accent" /> {{ __('Type a number') }}</label>
                </fieldset>
                @if ($numberMode === \App\Actions\Customers\CreateEconomicCustomer::NUMBER_TYPED)
                    <x-ui.field :label="__('Number')" for="create-customer-number" name="customer_number" :hint="__('Checked to be free in e-conomic first.')" required>
                        <x-ui.input id="create-customer-number" name="customer_number" wire:model="customerNumber" inputmode="numeric" :invalid="$errors->has('customer_number')" required />
                    </x-ui.field>
                @endif
                <p class="text-sm text-text-muted">
                    {{ __('Currency :currency (the source\'s). Payment terms, customer group and layout come from the invoicing defaults.', ['currency' => $client->source->default_currency]) }}
                </p>
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showCreate', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="create-customer-form" target="create">{{ __('Create and link') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
