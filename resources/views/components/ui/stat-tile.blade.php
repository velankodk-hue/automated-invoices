{{--
    Dashboard number tile.
    Props:
      label    what is counted
      value    the number or short text
      hint     muted line under the value
      variant  App\Enums\Tone or its value (colours the marker dot; default neutral)
      href     make the tile a link
--}}
@props(['label', 'value', 'hint' => null, 'variant' => 'neutral', 'href' => null])

@php
    $tag = $href ? 'a' : 'div';
    $tone = \App\Enums\Tone::coerce($variant);
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class('flex flex-col gap-1 rounded-card border border-border bg-surface px-4.5 py-4 text-text hover:text-text') }}>
    <span class="flex items-center gap-2 text-sm text-text-muted">
        <span @class([
            'size-2 rounded-full',
            'bg-border-strong' => $tone === \App\Enums\Tone::Neutral,
            'bg-attention-badge' => $tone === \App\Enums\Tone::Attention,
            'bg-danger' => $tone === \App\Enums\Tone::Danger,
            'bg-queued-text' => $tone === \App\Enums\Tone::Queued,
            'bg-accent' => $tone === \App\Enums\Tone::Done,
        ]) aria-hidden="true"></span>
        {{ $label }}
    </span>
    <span class="font-display text-2xl font-semibold tabular-nums">{{ $value }}</span>
    @if ($hint)
        <span class="text-sm text-text-muted">{{ $hint }}</span>
    @endif
</{{ $tag }}>
