<div class="flex max-w-3xl flex-col gap-5" @if ($connected && $loadError === null && ! $checked) wire:init="checkDefaults" @endif>
    @if (! $connected)
        <x-ui.card :padded="false">
            <x-ui.empty-state icon="link" :title="__('e-conomic is not connected')">
                {{ __('The defaults are chosen from e-conomic\'s layouts, payment terms, VAT zones and products. Connect e-conomic first.') }}
                <x-slot:action>
                    <x-ui.button wire:click="$parent.$set('tab', 'connection')" icon="link">{{ __('Go to e-conomic connection') }}</x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        @if ($loadError)
            <x-ui.alert variant="danger" :title="__('e-conomic could not be read')">{{ $loadError }}</x-ui.alert>
        @endif

        @if ($connected && $loadError === null && ! $checked)
            {{-- The saved values are being checked against e-conomic (cached answers, so usually instant). --}}
            <p class="flex items-center gap-2 text-sm text-text-muted" role="status">
                <x-ui.skeleton width="w-4" height="h-4" class="rounded-full" />
                {{ __('Checking the saved values against e-conomic…') }}
            </p>
        @endif

        @error('economic')
            <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
        @enderror

        <x-ui.card>
            <form wire:submit="save" class="flex flex-col gap-6">
                <div class="flex items-center justify-between gap-4">
                    <x-ui.section-heading>{{ __('Invoice') }}</x-ui.section-heading>
                    <x-ui.button variant="ghost" size="sm" icon="arrow-path" wire:click="refreshReferenceData">{{ __('Refresh from e-conomic') }}</x-ui.button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.field :label="__('Layout')" for="layout" name="default_layout_number" required>
                        <x-ui.select id="layout" wire:model="layout" :options="$reference['layouts'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('default_layout_number')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('Payment terms')" for="payment-terms" name="default_payment_terms_number" required>
                        <x-ui.select id="payment-terms" wire:model="paymentTerms" :options="$reference['paymentTerms'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('default_payment_terms_number')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('VAT zone')" for="vat-zone" name="default_vat_zone_number" required>
                        <x-ui.select id="vat-zone" wire:model="vatZone" :options="$reference['vatZones'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('default_vat_zone_number')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('Customer group')" for="customer-group" name="customer_group_number" :hint="__('For customers created from the app.')" required>
                        <x-ui.select id="customer-group" wire:model="customerGroup" :options="$reference['customerGroups'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('customer_group_number')" required />
                    </x-ui.field>
                </div>

                <x-ui.section-heading>{{ __('Products') }}</x-ui.section-heading>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.field :label="__('International transfer')" for="product-international" name="product_international" required>
                        <x-ui.select id="product-international" wire:model="productInternational" :options="$reference['products'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('product_international')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('Domestic transfer')" for="product-domestic" name="product_domestic" required>
                        <x-ui.select id="product-domestic" wire:model="productDomestic" :options="$reference['products'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('product_domestic')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('Merchant charge')" for="product-merchant-charge" name="product_merchant_charge" required>
                        <x-ui.select id="product-merchant-charge" wire:model="productMerchantCharge" :options="$reference['products'] ?? []" :placeholder="__('Choose…')" :invalid="$errors->has('product_merchant_charge')" required />
                    </x-ui.field>
                </div>

                <x-ui.section-heading>{{ __('Charges and customers') }}</x-ui.section-heading>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.field :label="__('Merchant charge rate (%)')" for="merchant-charge-rate" name="merchant_charge_rate" :hint="__('Added for clients who pay by link, e.g. 4.')" required>
                        <x-ui.input id="merchant-charge-rate" wire:model="merchantChargeRate" inputmode="decimal" :invalid="$errors->has('merchant_charge_rate')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('Ad hoc customer number')" for="adhoc-customer" name="adhoc_customer_number" :hint="__('The e-conomic customer for ad hoc clients.')" required>
                        <x-ui.input id="adhoc-customer" wire:model="adhocCustomerNumber" inputmode="numeric" :invalid="$errors->has('adhoc_customer_number')" required />
                    </x-ui.field>
                    <x-ui.field :label="__('Missed-run alert (hours)')" for="missed-run-hours" name="missed_run_alert_hours" required>
                        <x-ui.input id="missed-run-hours" wire:model="missedRunAlertHours" inputmode="numeric" :invalid="$errors->has('missed_run_alert_hours')" required />
                    </x-ui.field>
                </div>

                <x-ui.toggle wire:model="autoLinkCustomers" :label="__('Link clients automatically')" :description="__('Only when the name and the email both match one e-conomic customer exactly.')" />

                <x-ui.section-heading>{{ __('Draft invoices') }}</x-ui.section-heading>
                <x-ui.field :label="__('Heading')" for="heading-template" name="heading_template" :hint="__('Placeholders: {hire_ref}, {booking_ref}, {client_reference}, {service_date}. A part in [ ] is left out when a placeholder in it is empty, e.g. Hire {hire_ref}[ · Your ref: {client_reference}].')">
                    <x-ui.input id="heading-template" name="heading_template" wire:model="headingTemplate" maxlength="250" :invalid="$errors->has('heading_template')" />
                </x-ui.field>
                <x-ui.toggle wire:model="autoCreateDrafts" :label="__('Create drafts automatically')" :description="__('Hires with no blockers become draft invoices in e-conomic on their own. Off: they wait as \'Queued (drafts paused)\' until someone uses \'Create drafts now\'. Turning it on creates drafts for every hire queued now.')" />

                <div><x-ui.button type="submit" target="save">{{ __('Save') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    @endif
</div>
