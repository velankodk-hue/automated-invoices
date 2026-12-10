{{-- Placeholder body for sections a later phase builds. Expects $icon and $phase. --}}
<x-ui.card :padded="false">
    <x-ui.empty-state :icon="$icon" :title="__('Coming soon')">
        {{ __('This section is built in phase :phase.', ['phase' => $phase]) }}
    </x-ui.empty-state>
</x-ui.card>
