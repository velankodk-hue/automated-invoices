{{--
    Checkbox with an optional inline label.
    Props:
      label    text next to the box (omit and pass aria-label for table cells)
      invalid  bool
--}}
@props(['label' => null, 'invalid' => false])

@php
    $box = \App\Support\View\ControlState::identify($attributes->merge(['type' => 'checkbox']))->class([
        'size-4 shrink-0 cursor-pointer rounded-sm disabled:cursor-not-allowed disabled:opacity-60 border bg-surface accent-accent',
        'border-border-strong' => ! $invalid,
        'border-danger-border' => $invalid,
    ]);
@endphp

@if ($label !== null)
    <label for="{{ $box->get('id') }}" class="inline-flex cursor-pointer items-center gap-2 text-base text-text has-disabled:cursor-not-allowed has-disabled:text-text-muted">
        <input {{ $box }} @if ($invalid) aria-invalid="true" @endif>
        <span>{{ $label }}</span>
    </label>
@else
    <input {{ $box }} @if ($invalid) aria-invalid="true" @endif>
@endif
