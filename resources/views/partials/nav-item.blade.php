{{-- One sidebar link. Expects $item (App\Support\Navigation\MenuItem). --}}
@php
    $active = $item->isActive();
@endphp

<a
    href="{{ $item->url() }}"
    @if ($active) aria-current="page" @endif
    @class([
        'flex items-center gap-2.5 rounded-control px-2.5 py-2.5 text-base',
        'bg-ink-raised font-medium text-white hover:text-white' => $active,
        'text-ink-text hover:bg-ink-raised hover:text-white' => ! $active,
    ])
>
    @svg('heroicon-o-'.$item->icon, 'size-[18px] shrink-0', ['aria-hidden' => 'true'])
    <span>{{ __($item->label) }}</span>
    <x-ui.badge :count="$item->badgeCount()" class="ml-auto" />
</a>
