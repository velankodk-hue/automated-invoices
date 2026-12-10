{{--
    Row of x-ui.filter-pill elements. Arrow keys, Home and End move between pills.
    Props:
      label  accessible name for the group
--}}
@props(['label'])

<div
    role="tablist"
    aria-label="{{ $label }}"
    x-data
    x-on:keydown.right.prevent="$focus.within($el).wrap().next()"
    x-on:keydown.left.prevent="$focus.within($el).wrap().previous()"
    x-on:keydown.home.prevent="$focus.within($el).first()"
    x-on:keydown.end.prevent="$focus.within($el).last()"
    {{ $attributes->class('flex flex-wrap gap-1.5') }}
>
    {{ $slot }}
</div>
