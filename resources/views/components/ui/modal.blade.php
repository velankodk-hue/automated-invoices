{{--
    Centred dialog. Open/close through a Livewire boolean (wire:model="showLinkModal"),
    or without Livewire via window events: $dispatch('open-modal', 'name') / 'close-modal'.
    Esc and the scrim close it; focus stays inside while open. A modal opened over a bottom
    sheet sits above it, and Esc closes only the modal.
    Props:
      title  heading (also the accessible name)
      name   id for the window events (default: the wire:model property)
      width  Tailwind max-width class (default max-w-lg)
    Slots:
      default  body
      footer   actions, right-aligned
--}}
@props(['title', 'name' => null, 'width' => 'max-w-lg'])

@php
    $model = $attributes->wire('model')->value();
    // Stable across Livewire renders, so aria-labelledby never churns.
    $id = $name ?? $model ?? 'modal-'.\Illuminate\Support\Str::slug($title);
@endphp

<div
    x-data="{ open: {{ $model ? "\$wire.entangle('{$model}').live" : 'false' }} }"
    x-on:open-modal.window="if ($event.detail === @js($id)) open = true"
    x-on:close-modal.window="if ($event.detail === @js($id)) open = false"
    {{ $attributes->whereDoesntStartWith('wire:model') }}
>
    <template x-teleport="body">
        <div
            x-cloak
            x-show="open"
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-[55] flex items-center justify-center bg-scrim/70 p-6"
            x-on:click.self="open = false"
        >
            <div
                x-show="open"
                x-trap.inert.noscroll="open"
                x-on:keydown.escape.stop="open = false"
                role="dialog"
                aria-modal="true"
                aria-labelledby="{{ $id }}-title"
                class="{{ $width }} flex max-h-[85vh] w-full flex-col rounded-card bg-surface text-text"
            >
                <div class="flex items-center justify-between gap-4 border-b border-border px-6 py-4">
                    <h2 id="{{ $id }}-title" class="font-display text-xl font-semibold">{{ $title }}</h2>
                    <x-ui.icon-button icon="x-mark" :label="__('Close')" variant="ghost" size="sm" x-on:click="open = false" />
                </div>
                <div class="overflow-y-auto px-6 py-5">{{ $slot }}</div>
                @isset($footer)
                    <div class="flex flex-wrap justify-end gap-2.5 border-t border-border px-6 py-4">{{ $footer }}</div>
                @endisset
            </div>
        </div>
    </template>
</div>
