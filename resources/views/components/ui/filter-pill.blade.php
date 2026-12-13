{{--
    Rounded status filter with a count. Place inside x-ui.filter-pills.
    Props:
      selected   bool: ink-filled
      count      int|null
      attention  bool: show the count as an amber badge (e.g. "Needs attention")
      href       render as a link
      navigate  bool|null: open the link with wire:navigate; null (default) = only for app pages (NavigateLink)
--}}
@props(['selected' => false, 'count' => null, 'attention' => false, 'href' => null, 'navigate' => null])

@php
    $tag = $href ? 'a' : 'button';
    $navigates = app(\App\Support\Navigation\NavigateLink::class)->shouldNavigate($href, $navigate);
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" @if ($navigates) wire:navigate @endif @else type="button" @endif
    role="tab"
    aria-selected="{{ $selected ? 'true' : 'false' }}"
    tabindex="{{ $selected ? '0' : '-1' }}"
    {{ $attributes->class([
        'inline-flex h-pill items-center gap-2 rounded-pill border px-3.5 text-base whitespace-nowrap transition-colors',
        'border-ink bg-ink font-medium text-white hover:text-white' => $selected,
        'border-border-strong bg-surface text-text-secondary hover:bg-surface-muted hover:text-text' => ! $selected,
    ]) }}
>
    {{ $slot }}
    @if ($count !== null)
        @if ($attention && $count > 0)
            <x-ui.badge :count="$count" />
        @else
            <span @class(['tabular-nums', 'text-ink-text' => $selected, 'text-text-muted' => ! $selected])>{{ $count }}</span>
        @endif
    @endif
</{{ $tag }}>
