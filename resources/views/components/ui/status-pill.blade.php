{{--
    Status pill. Colour carries meaning (design-direction.md).
    Props:
      status  App\Enums\Tone or its value: done | attention | danger | queued | neutral (default neutral)
      size    sm | md                                          (md = sheet header)
    Slots:
      default  the label
--}}
@props(['status' => 'neutral', 'size' => 'sm'])

@php
    $tone = \App\Enums\Tone::coerce($status);
@endphp

<span {{ $attributes->class([
    'inline-flex items-center gap-1 rounded-chip font-semibold whitespace-nowrap',
    'px-2 py-[3px] text-xs' => $size === 'sm',
    'px-2.5 py-[3px] text-sm' => $size === 'md',
    'bg-done-bg text-done-text' => $tone === \App\Enums\Tone::Done,
    'bg-attention-bg text-attention-text' => $tone === \App\Enums\Tone::Attention,
    'bg-danger-bg text-danger' => $tone === \App\Enums\Tone::Danger,
    'bg-queued-bg text-queued-text' => $tone === \App\Enums\Tone::Queued,
    'bg-neutral-bg text-neutral-text' => $tone === \App\Enums\Tone::Neutral,
]) }}>{{ $slot }}</span>
