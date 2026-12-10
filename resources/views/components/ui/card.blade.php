{{--
    White box with a hairline border.
    Props:
      padded  bool (default true)
      muted   bool, surface-muted background (invoice preview panel)
--}}
@props(['padded' => true, 'muted' => false])

<div {{ $attributes->class([
    'rounded-card border border-border',
    'p-4.5' => $padded,
    'bg-surface' => ! $muted,
    'bg-surface-muted' => $muted,
]) }}>{{ $slot }}</div>
