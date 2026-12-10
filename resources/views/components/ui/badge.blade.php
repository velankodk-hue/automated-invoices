{{--
    Numeric count badge. Hidden when the count is 0 or null.
    Props:
      count    int|null
      variant  attention | danger | neutral   (default attention: amber, for blockers)
--}}
@props(['count' => null, 'variant' => 'attention'])

@if ($count)
    <span {{ $attributes->class([
        'inline-flex min-w-5 items-center justify-center rounded-full px-2 text-xs leading-5 font-semibold tabular-nums',
        'bg-attention-badge text-attention-badge-text' => $variant === 'attention',
        'bg-danger text-white' => $variant === 'danger',
        'bg-neutral-bg text-neutral-text' => $variant === 'neutral',
    ]) }}>{{ $count }}</span>
@endif
