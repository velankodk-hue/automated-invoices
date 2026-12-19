<div class="contents">
    <x-ui.page-header :title="__('Settings')" :subtitle="__('The e-conomic connection, invoicing defaults, import sources and who can do what.')" />

    <x-ui.tabs :label="__('Settings sections')">
        @foreach ($tabs as $key => $label)
            <x-ui.tabs.tab
                wire:key="tab-{{ $key }}"
                wire:click="$set('tab', '{{ $key }}')"
                :active="$tab === $key"
                controls="settings-panel"
            >{{ __($label) }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div id="settings-panel" role="tabpanel" class="flex flex-col gap-5">
        @if ($tab === 'users')
            <x-ui.tabs :label="__('Users & roles')" class="-mt-1">
                @foreach ($sections as $key => $label)
                    <x-ui.tabs.tab
                        wire:key="section-{{ $key }}"
                        wire:click="$set('section', '{{ $key }}')"
                        :active="$section === $key"
                        controls="users-panel"
                    >{{ __($label) }}</x-ui.tabs.tab>
                @endforeach
            </x-ui.tabs>

            <div id="users-panel" role="tabpanel">
                @switch ($section)
                    @case('roles')
                        <livewire:settings.roles wire:key="settings-roles" />
                        @break
                    @case('security')
                        <livewire:settings.security wire:key="settings-security" />
                        @break
                    @default
                        <livewire:settings.users wire:key="settings-users" />
                @endswitch
            </div>
        @elseif ($tab === 'connection')
            <livewire:settings.economic-connection wire:key="settings-connection" />
        @elseif ($tab === 'invoicing')
            {{-- Deferred only while e-conomic's lists aren't cached, so a warm cache renders at once. --}}
            <livewire:settings.invoicing-defaults wire:key="settings-invoicing" :defer="$deferInvoicing" />
        @elseif ($tab === 'sources')
            <livewire:settings.sources wire:key="settings-sources" />
        @elseif ($tab === 'addresses')
            <livewire:settings.addresses wire:key="settings-addresses" />
        @elseif ($tab === 'retention')
            <livewire:settings.data-retention wire:key="settings-retention" />
        @elseif ($tab === 'logs')
            <x-ui.tabs :label="__('Logs')" class="-mt-1">
                @foreach ($logSections as $key => $label)
                    <x-ui.tabs.tab
                        wire:key="log-section-{{ $key }}"
                        wire:click="$set('logSection', '{{ $key }}')"
                        :active="$logSection === $key"
                        controls="logs-panel"
                    >{{ __($label) }}</x-ui.tabs.tab>
                @endforeach
            </x-ui.tabs>

            <div id="logs-panel" role="tabpanel">
                @if ($logSection === 'activity')
                    <livewire:settings.activity-log wire:key="settings-activity" />
                @else
                    <livewire:settings.api-logs wire:key="settings-logs" />
                @endif
            </div>
        @else
            @include('partials.coming-soon', [
                'icon' => 'cog-6-tooth',
                'phase' => 9,
            ])
        @endif
    </div>
</div>
