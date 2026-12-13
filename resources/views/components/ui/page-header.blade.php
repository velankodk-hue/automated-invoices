{{--
    Page title row.
    Props:
      title     page title (Space Grotesk, 28px)
      subtitle  one-line description
      search    accessible label for a ⌘K search box (omit for none)
      searchPlaceholder
      searchModel  Livewire property for the search box (wire:model.live.debounce)
    Slots:
      actions  buttons on the right (after the search box)
--}}
@props(['title', 'subtitle' => null, 'search' => null, 'searchPlaceholder' => null, 'searchModel' => null])

<header {{ $attributes->class('flex flex-wrap items-end justify-between gap-4') }}>
    <div class="min-w-0">
        {{-- tabindex -1: resources/js/app.js moves focus here after wire:navigate, for screen readers. --}}
        <h1 tabindex="-1" class="font-display outline-none text-page-title font-semibold tracking-title text-text">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1.5 text-base text-text-muted">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($search || isset($actions))
        <div class="flex flex-wrap items-center gap-2.5">
            @if ($search)
                <x-ui.search
                    :label="$search"
                    :placeholder="$searchPlaceholder"
                    shortcut="k"
                    :model="$searchModel"
                />
            @endif
            {{ $actions ?? '' }}
        </div>
    @endif
</header>
