{{--
    Square button with only an icon.
    Props:
      icon     Heroicon name (outline), required
      label    accessible name, required (becomes aria-label and title)
      variant  secondary | ghost | ink   (default secondary; ink = on the dark sidebar)
      size     sm | md                   (default md)
      type     button type               (default button)
--}}
@props([
    'icon',
    'label' => null,
    'variant' => 'secondary',
    'size' => 'md',
    'type' => 'button',
])

@php
    if (! is_string($label) || trim($label) === '') {
        throw new InvalidArgumentException('x-ui.icon-button needs a label for screen readers.');
    }
@endphp

<button
    type="{{ $type }}"
    aria-label="{{ $label }}"
    title="{{ $label }}"
    {{ $attributes->class([
        'inline-flex shrink-0 items-center justify-center rounded-control transition-colors disabled:cursor-not-allowed disabled:opacity-60',
        'size-control' => $size === 'md',
        'size-control-sm' => $size === 'sm',
        'border border-border-strong bg-surface text-text-secondary hover:bg-surface-muted' => $variant === 'secondary',
        'text-text-secondary hover:bg-neutral-bg' => $variant === 'ghost',
        'text-ink-text hover:bg-ink-raised hover:text-white' => $variant === 'ink',
    ]) }}
>
    @svg('heroicon-o-'.$icon, 'size-4', ['aria-hidden' => 'true'])
</button>
