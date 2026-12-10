{{--
    Body cell.
    Props:
      align    left | right
      numeric  bool, right-aligned tabular numbers
      header   bool, render as <th scope="row"> (the row's identifier, e.g. hire ref)
      muted    bool, secondary text colour
--}}
@props(['align' => 'left', 'numeric' => false, 'header' => false, 'muted' => false])

@php
    $tag = $header ? 'th' : 'td';
@endphp

<{{ $tag }}
    @if ($header) scope="row" @endif
    {{ $attributes->class([
        'px-3.5 py-3 align-middle',
        'font-semibold text-text' => $header,
        'text-text-secondary' => $muted,
        'text-right tabular-nums' => $numeric || $align === 'right',
    ]) }}
>{{ $slot }}</{{ $tag }}>
