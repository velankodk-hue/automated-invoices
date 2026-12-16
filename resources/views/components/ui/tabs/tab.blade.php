{{--
    One tab.
    Props:
      active  bool
      count   int|null, shown after the label
      attention bool, show a count above 0 as an amber badge
      href    link (for ?tab= without Livewire); otherwise use wire:click="$set('tab', '…')"
      navigate  bool|null: open the link with wire:navigate; null (default) = only for app pages (NavigateLink)
      controls id of the panel this tab shows
--}}
@props(['active' => false, 'count' => null, 'attention' => false, 'href' => null, 'controls' => null, 'navigate' => null])

@php
    $tag = $href ? 'a' : 'button';
    $navigates = app(\App\Support\Navigation\NavigateLink::class)->shouldNavigate($href, $navigate);
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @if ($navigates) wire:navigate @endif @else type="button" @endif
    role="tab"
    aria-selected="{{ $active ? 'true' : 'false' }}"
    tabindex="{{ $active ? '0' : '-1' }}"
    @if ($controls) aria-controls="{{ $controls }}" @endif
    {{ $attributes->class([
        '-mb-px inline-flex items-center gap-2 border-b-2 pb-3 text-base whitespace-nowrap transition-colors',
        'border-accent font-semibold text-text hover:text-text' => $active,
        'border-transparent text-text-muted hover:text-text' => ! $active,
    ]) }}
>
    {{ $slot }}
    @if ($count !== null)
        @if ($attention && $count > 0)
            <x-ui.badge :count="$count" />
        @else
            <span class="text-sm text-text-muted tabular-nums">{{ $count }}</span>
        @endif
    @endif
</{{ $tag }}>
