{{--
    Initials in a circle.
    Props:
      initials  1–2 letters
--}}
@props(['initials'])

<span {{ $attributes->class('flex size-7 shrink-0 items-center justify-center rounded-full bg-ink-avatar text-xs font-semibold text-white') }} aria-hidden="true">{{ $initials }}</span>
