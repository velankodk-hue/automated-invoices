{{--
    Blocker summary card: what blocks how many items and what one fix unblocks.
    Props:
      label  blocker type, e.g. "Client not linked"
      count  int
      hint   action hint, e.g. "Link 1 client → unblocks 2" (teal when count > 0)
      href   render as a link (otherwise a button; add wire:click)
--}}
@props(['label', 'count' => 0, 'hint' => null, 'href' => null])

@php
    $tag = $href ? 'a' : 'button';
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @else type="button" @endif
    {{ $attributes->class('flex flex-col gap-1 rounded-card border border-border bg-surface px-4 py-3.5 text-left text-text transition-colors hover:border-border-strong hover:text-text') }}
>
    <span class="text-sm text-text-muted">{{ $label }}</span>
    <span class="font-display text-2xl font-semibold tabular-nums">{{ $count }}</span>
    @if ($hint)
        <span @class(['text-sm', 'font-medium text-accent' => $count > 0, 'text-text-muted' => $count <= 0])>{{ $hint }}</span>
    @endif
</{{ $tag }}>
