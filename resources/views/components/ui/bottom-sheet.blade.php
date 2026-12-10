{{--
    Detail view that slides up over the page (used for every detail view).
    Open/close through a Livewire boolean (wire:model="showSheet") or window events
    $dispatch('open-sheet', 'name') / 'close-sheet'. Esc, the scrim and X close it; focus stays inside.
    Props:
      title  heading, e.g. the hire ref (Space Grotesk 26px)
      name   id for the window events (default: the wire:model property)
    Slots:
      meta     next to the title: status pill, client, amount…
      actions  header buttons before the close button (e.g. Exclude)
      banner   blocker banners under the header
      tabs     x-ui.tabs for sub-sections
      toolbar  row of controls above the body
      default  body (scrolls inside the sheet)
--}}
@props(['title', 'name' => null])

@php
    $model = $attributes->wire('model')->value();
    // Stable across Livewire renders, so aria-labelledby never churns.
    $id = $name ?? $model ?? 'sheet-'.\Illuminate\Support\Str::slug($title);
@endphp

<div
    x-data="{ open: {{ $model ? "\$wire.entangle('{$model}').live" : 'false' }} }"
    x-on:open-sheet.window="if ($event.detail === @js($id)) open = true"
    x-on:close-sheet.window="if ($event.detail === @js($id)) open = false"
    {{ $attributes->whereDoesntStartWith('wire:model') }}
>
    <template x-teleport="body">
        {{-- The wrapper waits for the children's leave transitions before hiding. --}}
        <div x-cloak x-show="open" x-transition:leave="duration-200" class="fixed inset-0 z-50 flex flex-col justify-end">
            <div
                x-show="open"
                x-transition.opacity.duration.200ms
                class="absolute inset-0 bg-scrim/80"
                x-on:click="open = false"
                aria-hidden="true"
            ></div>

            <section
                x-show="open"
                x-trap.inert.noscroll="open"
                x-on:keydown.escape.stop="open = false"
                x-transition:enter="transition duration-200 ease-out"
                x-transition:enter-start="translate-y-full"
                x-transition:enter-end="translate-y-0"
                x-transition:leave="transition duration-150 ease-in"
                x-transition:leave-start="translate-y-0"
                x-transition:leave-end="translate-y-full"
                role="dialog"
                aria-modal="true"
                aria-labelledby="{{ $id }}-title"
                class="relative flex max-h-[85vh] flex-col rounded-t-sheet bg-surface text-text shadow-sheet"
            >
                <div class="flex justify-center pt-2.5" aria-hidden="true">
                    <span class="h-[5px] w-11 rounded-full bg-border-strong"></span>
                </div>

                <header class="flex flex-wrap items-center justify-between gap-4 border-b border-border px-8 pt-3.5 pb-4.5">
                    <div class="flex min-w-0 flex-wrap items-center gap-3.5">
                        <h2 id="{{ $id }}-title" class="font-display text-sheet-title font-semibold">{{ $title }}</h2>
                        {{ $meta ?? '' }}
                    </div>
                    <div class="flex items-center gap-2.5">
                        {{ $actions ?? '' }}
                        <x-ui.icon-button icon="x-mark" :label="__('Close')" x-on:click="open = false" />
                    </div>
                </header>

                <div class="overflow-y-auto">
                    @isset($banner)
                        <div class="flex flex-col gap-3 px-8 pt-5">{{ $banner }}</div>
                    @endisset
                    @isset($tabs)
                        <div class="sticky top-0 z-10 bg-surface pt-4.5">{{ $tabs }}</div>
                    @endisset
                    @isset($toolbar)
                        <div class="px-8 pt-4">{{ $toolbar }}</div>
                    @endisset
                    <div class="px-8 pt-6 pb-8">{{ $slot }}</div>
                </div>
            </section>
        </div>
    </template>
</div>
