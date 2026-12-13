{{--
    Search box with a keyboard-shortcut hint; the shortcut focuses it.
    Props:
      label        accessible label (visually hidden)
      placeholder
      shortcut     k | f   (⌘K / Ctrl+K or ⌘F / Ctrl+F; default k)
      width        Tailwind width class (default w-70)
      model        Livewire property to bind (wire:model.live.debounce.400ms)
    Other attributes pass to the <input>.
--}}
@props(['label', 'placeholder' => null, 'shortcut' => 'k', 'width' => 'w-70', 'model' => null])

@php
    $key = strtolower($shortcut);
    $inputAttributes = \App\Support\View\ControlState::identify($model ? $attributes->merge(['name' => $model]) : $attributes);
@endphp

<label
    x-data="{ mac: navigator.platform.toUpperCase().includes('MAC') }"
    x-on:keydown.{{ $key }}.meta.window.prevent="$refs.input.focus(); $refs.input.select()"
    x-on:keydown.{{ $key }}.ctrl.window.prevent="$refs.input.focus(); $refs.input.select()"
    class="{{ $width }} flex h-control max-w-full items-center gap-2 rounded-control border border-border-strong bg-surface px-3 focus-within:border-accent focus-within:outline-2 focus-within:outline-accent"
>
    @svg('heroicon-o-magnifying-glass', 'size-4 shrink-0 text-text-muted', ['aria-hidden' => 'true'])
    <span class="sr-only">{{ $label }}</span>
    <input
        x-ref="input"
        type="search"
        placeholder="{{ $placeholder }}"
        @if ($model) wire:model.live.debounce.400ms="{{ $model }}" @endif
        {{ $inputAttributes->class('min-w-0 flex-1 bg-transparent text-base text-text outline-none placeholder:text-text-muted') }}
    >
    <kbd class="rounded-sm border border-border-strong px-1.5 font-sans text-xs text-text-muted" aria-hidden="true">
        <span x-text="mac ? '⌘' : 'Ctrl+'">⌘</span>{{ strtoupper($key) }}
    </kbd>
</label>
