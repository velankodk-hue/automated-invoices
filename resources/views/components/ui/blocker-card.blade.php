{{--
    Blocker summary card: what blocks how many items and what one fix unblocks.
    Props:
      label  blocker type, e.g. "Client not linked"
      count  int
      hint   action hint, e.g. "Link 1 client → unblocks 2" (teal when count > 0)
      href   render as a link (otherwise a button; add wire:click)
      navigate  bool|null: open the link with wire:navigate; null (default) = only for app pages (NavigateLink)
--}}
@props(['label', 'count' => 0, 'hint' => null, 'href' => null, 'navigate' => null])

@php
    $tag = $href ? 'a' : 'button';
    $navigates = app(\App\Support\Navigation\NavigateLink::class)->shouldNavigate($href, $navigate);
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @if ($navigates) wire:navigate @endif @else type="button" @endif
    {{ $attributes->class('flex flex-col gap-1 rounded-card border border-border bg-surface px-4 py-3.5 text-left text-text transition-colors hover:border-border-strong hover:text-text') }}
>
    <span class="text-sm text-text-muted">{{ $label }}</span>
    <span class="font-display text-2xl font-semibold tabular-nums">{{ $count }}</span>
    @if ($hint)
        <span @class(['text-sm', 'font-medium text-accent' => $count > 0, 'text-text-muted' => $count <= 0])>{{ $hint }}</span>
    @endif
</{{ $tag }}>
