<div class="contents">
    <x-ui.page-header :title="__('Settings')" :subtitle="__('The e-conomic connection, invoicing defaults and import sources.')" />

    <x-ui.tabs :label="__('Settings sections')">
        @foreach (\App\Livewire\Pages\Settings::TABS as $key => $label)
            <x-ui.tabs.tab
                wire:key="tab-{{ $key }}"
                wire:click="$set('tab', '{{ $key }}')"
                :active="$tab === $key"
                controls="settings-panel"
            >{{ __($label) }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div id="settings-panel" role="tabpanel">
        @include('partials.coming-soon', [
            'icon' => 'cog-6-tooth',
            'phase' => match ($tab) { 'connection', 'invoicing' => 4, 'sources' => 5, 'addresses' => 6, 'users' => 2, default => 9 },
        ])
    </div>
</div>
