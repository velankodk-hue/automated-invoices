{{--
    Native select.
    Props:
      invalid      bool (also automatic from the error bag, like x-ui.input)
      options      array value => label (optional; or pass <option>s in the slot)
      placeholder  first, empty option
      value        selected value for non-Livewire forms (Livewire uses wire:model)
--}}
@props(['invalid' => false, 'options' => [], 'placeholder' => null, 'value' => null])

@php
    $state = \App\Support\View\ControlState::for($attributes, (bool) $invalid, $errors ?? null);
    $controlAttributes = $state->attributes;
    $isInvalid = $state->invalid;
@endphp

<div class="relative">
    <select
        {{ $controlAttributes->class([
            'block h-control w-full appearance-none rounded-control border bg-surface pr-9 pl-3 text-base text-text',
            'disabled:cursor-not-allowed disabled:bg-surface-muted disabled:text-text-muted',
            'focus:border-accent focus:outline-2 focus:outline-offset-0 focus:outline-accent',
            'border-border-strong' => ! $isInvalid,
            'border-danger-border' => $isInvalid,
        ]) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $label)
            <option value="{{ $optionValue }}" @selected($value !== null && (string) $value === (string) $optionValue)>{{ $label }}</option>
        @endforeach
        {{ $slot }}
    </select>
    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-text-muted">
        @svg('heroicon-o-chevron-down', 'size-4', ['aria-hidden' => 'true'])
    </span>
</div>
