{{--
    Inline message.
    Props:
      variant  info | warning | danger | success, or an App\Enums\Tone   (default info)
      title    optional bold first line
    Slots:
      default  message
      actions  optional buttons on the right
--}}
@props(['variant' => 'info', 'title' => null])

@php
    $tone = \App\Enums\Tone::coerce($variant);
    $tone = $tone === \App\Enums\Tone::Neutral ? \App\Enums\Tone::Queued : $tone;
    $icon = match ($tone) {
        \App\Enums\Tone::Attention => 'exclamation-triangle',
        \App\Enums\Tone::Danger => 'x-circle',
        \App\Enums\Tone::Done => 'check-circle',
        default => 'information-circle',
    };
@endphp

<div
    role="{{ $tone === \App\Enums\Tone::Danger ? 'alert' : 'status' }}"
    {{ $attributes->class([
        'flex items-start gap-3 rounded-card border px-4 py-3 text-sm',
        'border-queued-bg bg-queued-bg text-queued-text' => $tone === \App\Enums\Tone::Queued,
        'border-attention-border bg-attention-panel text-attention-text' => $tone === \App\Enums\Tone::Attention,
        'border-danger-border bg-danger-bg text-danger' => $tone === \App\Enums\Tone::Danger,
        'border-done-bg bg-done-bg text-done-text' => $tone === \App\Enums\Tone::Done,
    ]) }}
>
    @svg('heroicon-o-'.$icon, 'mt-px size-5 shrink-0', ['aria-hidden' => 'true'])
    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div>{{ $slot }}</div>
    </div>
    @isset($actions)
        <div class="flex shrink-0 gap-2">{{ $actions }}</div>
    @endisset
</div>
