{{--
    Row of controls above a table.
    Props:
      search            accessible label for the right-aligned search box (⌘F / Ctrl+F)
      searchPlaceholder
      searchModel       Livewire property for the search box
    Slots:
      primary  main action button(s)
      more     x-ui.dropdown.item entries for the "More" menu
      filters  selects, date ranges…
      icons    x-ui.icon-button entries
--}}
@props(['search' => null, 'searchPlaceholder' => null, 'searchModel' => null])

<div role="toolbar" aria-label="{{ __('Table actions') }}" {{ $attributes->class('flex flex-wrap items-center gap-2.5') }}>
    {{ $primary ?? '' }}

    @isset($more)
        <x-ui.dropdown align="start">
            <x-slot:trigger>
                <x-ui.button variant="secondary" icon="ellipsis-horizontal" aria-haspopup="menu" x-bind:aria-expanded="open">{{ __('More') }}</x-ui.button>
            </x-slot:trigger>
            {{ $more }}
        </x-ui.dropdown>
    @endisset

    @isset($filters)
        <div class="flex flex-wrap items-center gap-2.5">{{ $filters }}</div>
    @endisset

    @isset($icons)
        <div class="flex items-center gap-1.5">{{ $icons }}</div>
    @endisset

    @if ($search)
        <div class="ml-auto">
            <x-ui.search
                :label="$search"
                :placeholder="$searchPlaceholder"
                shortcut="f"
                width="w-64"
                :model="$searchModel"
            />
        </div>
    @endif
</div>
