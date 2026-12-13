{{--
    One sidebar link. Expects $item (App\Support\Navigation\MenuItem).
    The sidebar is persisted across wire:navigate, so the active state comes from wire:current
    (Livewire sets data-current after every navigation; resources/js/app.js keeps aria-current
    in step). The server marks the first render too, so it never flashes.
--}}
@php
    $active = $item->isActive();
@endphp

<a
    href="{{ $item->url() }}"
    wire:navigate.hover
    wire:current
    @if ($active) data-current aria-current="page" @endif
    class="flex items-center gap-2.5 rounded-control px-2.5 py-2.5 text-base text-ink-text hover:bg-ink-raised hover:text-white data-current:bg-ink-raised data-current:font-medium data-current:text-white"
>
    @svg('heroicon-o-'.$item->icon, 'size-[18px] shrink-0', ['aria-hidden' => 'true'])
    <span>{{ __($item->label) }}</span>
    @if ($item->badge !== null)
        <livewire:navigation.menu-badge :route="$item->route" :key="'menu-badge-'.$item->route" />
    @endif
</a>
