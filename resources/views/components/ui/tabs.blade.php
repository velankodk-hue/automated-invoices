{{--
    Tab bar with the accent underline. Arrow keys move between tabs.
    Pair with a Livewire property:  #[Url] public string $tab = 'overview';
    Props:
      label  accessible name for the tab list
      inset  bool, add the sheet's horizontal padding
    Slots:
      default  x-ui.tabs.tab elements
--}}
@props(['label', 'inset' => false])

<div
    role="tablist"
    aria-label="{{ $label }}"
    x-data
    x-on:keydown.right.prevent="$focus.within($el).wrap().next()"
    x-on:keydown.left.prevent="$focus.within($el).wrap().previous()"
    x-on:keydown.home.prevent="$focus.within($el).first()"
    x-on:keydown.end.prevent="$focus.within($el).last()"
    {{ $attributes->class(['flex flex-wrap gap-6 border-b border-border', 'px-8' => $inset]) }}
>
    {{ $slot }}
</div>
