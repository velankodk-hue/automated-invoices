{{--
    Text input. All attributes (wire:model, type, placeholder…) pass through.
    Props:
      invalid  bool, red border + aria-invalid. Also set automatically when the error bag
               has an error for the input's name or wire:model property.
      icon     Heroicon name shown inside on the left
    With an id, aria-describedby points at x-ui.field's hint, error and explanation.
--}}
@props(['invalid' => false, 'icon' => null])

@php
    $state = \App\Support\View\ControlState::for($attributes, (bool) $invalid, $errors ?? null);
    $controlAttributes = $state->attributes;
    $isInvalid = $state->invalid;
@endphp

@if ($icon)
    <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-text-muted">
            @svg('heroicon-o-'.$icon, 'size-4', ['aria-hidden' => 'true'])
        </span>
@endif
<input
    {{ $controlAttributes->merge(['type' => 'text'])->class([
        'block h-control w-full rounded-control border bg-surface px-3 text-base text-text placeholder:text-text-muted',
        'disabled:cursor-not-allowed disabled:bg-surface-muted disabled:text-text-muted',
        'focus:border-accent focus:outline-2 focus:outline-offset-0 focus:outline-accent',
        'pl-9' => $icon,
        'border-border-strong' => ! $isInvalid,
        'border-danger-border' => $isInvalid,
    ]) }}
>
@if ($icon)
    </div>
@endif
