{{--
    Multi-line text.
    Props:
      invalid  bool (also automatic from the error bag, like x-ui.input)
      rows     default 4
--}}
@props(['invalid' => false, 'rows' => 4])

@php
    $state = \App\Support\View\ControlState::for($attributes, (bool) $invalid, $errors ?? null);
    $controlAttributes = $state->attributes;
    $isInvalid = $state->invalid;
@endphp

<textarea
    rows="{{ $rows }}"
    {{ $controlAttributes->class([
        'block w-full rounded-control border bg-surface px-3 py-2 text-base text-text placeholder:text-text-muted',
        'disabled:cursor-not-allowed disabled:bg-surface-muted',
        'focus:border-accent focus:outline-2 focus:outline-offset-0 focus:outline-accent',
        'border-border-strong' => ! $isInvalid,
        'border-danger-border' => $isInvalid,
    ]) }}
>{{ $slot }}</textarea>
