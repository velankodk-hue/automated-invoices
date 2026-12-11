{{--
    One entry in x-ui.dropdown.
    Props:
      icon    Heroicon name
      href    link target (otherwise a button; add wire:click or type="submit")
      danger  bool, red text (destructive action)
    Disabled works only on the button form (no href): a link can't be disabled.
--}}
@props(['icon' => null, 'href' => null, 'danger' => false])

@php
    $tag = $href ? 'a' : 'button';
    $classes = [
        'flex w-full items-center gap-2.5 px-3 py-2 text-left text-base hover:bg-surface-muted focus:bg-surface-muted focus:outline-none disabled:opacity-60 disabled:hover:bg-transparent',
        'text-text hover:text-text' => ! $danger,
        'text-danger hover:text-danger' => $danger,
    ];
@endphp

<{{ $tag }}
    role="menuitem"
    tabindex="-1"
    @if ($href) href="{{ $href }}" @else type="{{ $attributes->get('type', 'button') }}" @endif
    {{ $attributes->except('type')->class($classes) }}
>
    @if ($icon)
        @svg('heroicon-o-'.$icon, 'size-4 shrink-0 text-text-muted', ['aria-hidden' => 'true'])
    @endif
    {{ $slot }}
</{{ $tag }}>
