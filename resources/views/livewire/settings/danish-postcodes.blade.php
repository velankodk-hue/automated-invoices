<div class="flex max-w-3xl flex-col gap-4">
    <x-ui.card>
        <div class="flex flex-col gap-4">
            <x-ui.section-heading>{{ __('Danish postcodes') }}</x-ui.section-heading>
            <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                <dt class="text-text-muted">{{ __('Postcodes') }}</dt>
                <dd class="tabular-nums">{{ $postcodes }}</dd>
                <dt class="text-text-muted">{{ __('Postcode and town pairs') }}</dt>
                <dd class="tabular-nums">{{ $towns }}</dd>
                <dt class="text-text-muted">{{ __('Last import') }}</dt>
                <dd><x-ui.datetime :value="$importedAt" /></dd>
            </dl>
            <p class="text-sm text-text-secondary">{{ __('A postcode counts as Danish only together with its town in the same address.') }}</p>
            <p class="text-xs text-text-muted">{{ __('Postcode data: GeoNames (geonames.org), licensed under CC BY 4.0.') }}</p>
        </div>
    </x-ui.card>
</div>
