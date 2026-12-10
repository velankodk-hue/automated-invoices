{{-- App shell: dark sidebar + content on the light ground (docs/design/design-direction.md). --}}
@php
    $menu = app(\App\Support\Navigation\MainMenu::class);
    $user = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-ground">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-50 focus:rounded-control focus:bg-surface focus:px-3 focus:py-2">{{ __('Skip to content') }}</a>

    <div
        x-data="{
            navOpen: false,
            desktop: window.matchMedia('(min-width: 1280px)').matches,
            init() {
                window.matchMedia('(min-width: 1280px)').addEventListener('change', (event) => {
                    this.desktop = event.matches;
                    if (event.matches) this.navOpen = false;
                });
            },
        }"
        class="flex min-h-screen"
    >
        {{-- Below 1280px the sidebar becomes a drawer. --}}
        <div x-cloak x-show="navOpen" x-transition.opacity class="fixed inset-0 z-30 bg-scrim/70 xl:hidden" x-on:click="navOpen = false" aria-hidden="true"></div>

        {{-- Off-canvas below xl: inert and out of the tab order while closed, focus trapped while open. --}}
        <nav
            id="main-navigation"
            aria-label="{{ __('Main') }}"
            x-bind:inert="! desktop && ! navOpen"
            x-trap="navOpen && ! desktop"
            x-on:keydown.escape="navOpen = false"
            x-bind:class="{ 'max-xl:-translate-x-full': ! navOpen }"
            class="fixed inset-y-0 left-0 z-40 flex w-sidebar shrink-0 flex-col gap-1 bg-ink px-3.5 py-5 text-ink-text transition-transform max-xl:-translate-x-full xl:sticky xl:top-0 xl:h-screen"
        >
            <div class="flex items-center gap-2.5 px-2 pt-1 pb-5">
                @include('partials.app-mark')
                <span class="min-w-0 flex-1 font-display text-md font-semibold text-white">{{ config('app.name') }}</span>
                <x-ui.icon-button icon="x-mark" :label="__('Close menu')" variant="ink" size="sm" class="xl:hidden" x-on:click="navOpen = false" />
            </div>

            @foreach ($menu->main() as $item)
                @include('partials.nav-item', ['item' => $item])
            @endforeach

            <div class="mt-auto flex flex-col gap-1 border-t border-ink-line pt-4">
                @foreach ($menu->footer() as $item)
                    @include('partials.nav-item', ['item' => $item])
                @endforeach

                <div class="px-2.5 py-2">
                    @include('partials.locale-toggle', ['dark' => true])
                </div>

                @if ($user)
                    <x-ui.dropdown dark align="start" width="w-52" class="w-full">
                        <x-slot:trigger>
                            <button type="button" aria-haspopup="menu" x-bind:aria-expanded="open" class="flex w-full items-center gap-2.5 rounded-control p-2.5 text-left hover:bg-ink-raised">
                                <x-ui.avatar :initials="$user->initials()" />
                                <span class="min-w-0 flex-1 text-sm leading-tight">
                                    <span class="block truncate text-white">{{ $user->name }}</span>
                                    {{-- Phase 2 shows the role here. --}}
                                    <span class="block truncate text-ink-text-muted">{{ $user->email }}</span>
                                </span>
                                @svg('heroicon-m-chevron-up-down', 'size-4 shrink-0 text-ink-text-muted', ['aria-hidden' => 'true'])
                                <span class="sr-only">{{ __('Account menu') }}</span>
                            </button>
                        </x-slot:trigger>

                        <x-ui.dropdown.item icon="user-circle" :href="route('account')">{{ __('Account') }}</x-ui.dropdown.item>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-ui.dropdown.item icon="arrow-right-start-on-rectangle" type="submit">{{ __('Log out') }}</x-ui.dropdown.item>
                        </form>
                    </x-ui.dropdown>
                @endif
            </div>
        </nav>

        <div class="flex min-w-0 flex-1 flex-col">
            <div class="flex items-center gap-3 border-b border-border bg-surface px-4 py-2.5 xl:hidden">
                <x-ui.icon-button icon="bars-3" :label="__('Open menu')" variant="ghost" x-on:click="navOpen = true" aria-controls="main-navigation" x-bind:aria-expanded="navOpen" />
                <span class="font-display font-semibold">{{ config('app.name') }}</span>
            </div>

            <main id="main" class="flex min-w-0 flex-1 flex-col gap-5 px-content-x py-content-y">
                {{ $slot }}
            </main>
        </div>
    </div>

    <x-ui.toasts />
</body>
</html>
