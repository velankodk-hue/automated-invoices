{{--
    On/off switch backed by a real checkbox, so wire:model and forms work as usual.
    Props:
      label        visible text (required for accessibility)
      description  smaller text under the label
--}}
@props(['label', 'description' => null])

@php
    $inputAttributes = \App\Support\View\ControlState::identify($attributes->merge(['type' => 'checkbox']));
@endphp

<label for="{{ $inputAttributes->get('id') }}" class="group inline-flex cursor-pointer items-start gap-3 has-disabled:cursor-not-allowed">
    <span class="relative mt-0.5 inline-flex shrink-0">
        <input role="switch" {{ $inputAttributes->class('peer sr-only') }}>
        <span class="h-5 w-9 rounded-full bg-border-strong transition-colors peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-disabled:opacity-60"></span>
        <span class="absolute top-0.5 left-0.5 size-4 rounded-full bg-white transition-transform peer-checked:translate-x-4"></span>
    </span>
    <span class="flex flex-col">
        <span class="text-base text-text group-has-disabled:text-text-muted">{{ $label }}</span>
        @if ($description)
            <span class="text-sm text-text-muted">{{ $description }}</span>
        @endif
    </span>
</label>
