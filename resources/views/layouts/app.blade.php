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

    <div class="flex min-h-screen">
        {{--
            Persisted across wire:navigate: rendered once per full page load, so its Alpine state,
            the open account menu and the badge components survive page swaps. Drawer state lives
            in Alpine.store('nav') and the desktop query in Alpine.data('sidebar') (resources/js/app.js),
            so the top bar outside this block can open it and nothing leaks on navigation.
        --}}
        @persist('sidebar')
        {{-- contents: the persist wrapper stays the flex item, so the nav is still sticky. --}}
        <div x-data="sidebar" class="contents">
            {{-- Below 1280px the sidebar becomes a drawer. --}}
            <div x-cloak x-show="$store.nav.open" x-transition.opacity class="fixed inset-0 z-30 bg-scrim/70 xl:hidden" x-on:click="$store.nav.open = false" aria-hidden="true"></div>

            {{-- Off-canvas below xl: inert and out of the tab order while closed, focus trapped while open. --}}
            <nav
                id="main-navigation"
                aria-label="{{ __('Main') }}"
                x-bind:inert="! desktop && ! $store.nav.open"
                x-trap="$store.nav.open && ! desktop"
                x-on:keydown.escape="$store.nav.open = false"
                x-bind:class="{ 'max-xl:-translate-x-full': ! $store.nav.open }"
                class="fixed inset-y-0 left-0 z-40 flex w-sidebar shrink-0 flex-col gap-1 bg-ink px-3.5 py-5 text-ink-text transition-transform max-xl:-translate-x-full xl:sticky xl:top-0 xl:h-screen"
            >
                <div class="flex items-center gap-2.5 px-2 pt-1 pb-5">
                    @include('partials.app-mark')
                    <span class="min-w-0 flex-1 font-display text-md font-semibold text-white">{{ config('app.name') }}</span>
                    @if ($user)
                        <livewire:navigation.notification-bell :persisted="true" :dark="true" key="notification-bell-sidebar" />
                    @endif
                    <x-ui.icon-button icon="x-mark" :label="__('Close menu')" variant="ink" size="sm" class="xl:hidden" x-on:click="$store.nav.open = false" />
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
                        {{-- Name and initials follow profile edits without a reload (Account dispatches profile-updated). --}}
                        <x-ui.dropdown dark align="start" width="w-52" class="w-full">
                            <x-slot:trigger>
                                <button
                                    type="button"
                                    aria-haspopup="menu"
                                    x-bind:aria-expanded="open"
                                    x-data="{ name: @js($user->name), initials: @js($user->initials()) }"
                                    x-on:profile-updated.window="name = $event.detail.name; initials = $event.detail.initials"
                                    class="flex w-full items-center gap-2.5 rounded-control p-2.5 text-left hover:bg-ink-raised"
                                >
                                    <x-ui.avatar :initials="$user->initials()" x-text="initials" />
                                    <span class="min-w-0 flex-1 text-sm leading-tight">
                                        <span class="block truncate text-white" x-text="name">{{ $user->name }}</span>
                                        <span class="block truncate text-ink-text-muted">{{ $user->roleLabel() }}</span>
                                    </span>
                                    @svg('heroicon-m-chevron-up-down', 'size-4 shrink-0 text-ink-text-muted', ['aria-hidden' => 'true'])
                                    <span class="sr-only">{{ __('Account menu') }}</span>
                                </button>
                            </x-slot:trigger>

                            <x-ui.dropdown.item icon="user-circle" :href="route('account')">{{ __('Account') }}</x-ui.dropdown.item>
                            {{-- A session form: it posts and reloads, never wire:navigate. --}}
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-ui.dropdown.item icon="arrow-right-start-on-rectangle" type="submit">{{ __('Log out') }}</x-ui.dropdown.item>
                            </form>
                        </x-ui.dropdown>
                    @endif
                </div>
            </nav>
        </div>
        @endpersist

        <div class="flex min-w-0 flex-1 flex-col">
            <div class="flex items-center gap-3 border-b border-border bg-surface px-4 py-2.5 xl:hidden">
                <x-ui.icon-button icon="bars-3" :label="__('Open menu')" variant="ghost" x-data x-on:click="$store.nav.open = true" aria-controls="main-navigation" x-bind:aria-expanded="$store.nav.open" />
                <span class="flex-1 font-display font-semibold">{{ config('app.name') }}</span>
                @if ($user)
                    <livewire:navigation.notification-bell key="notification-bell-top" />
                @endif
            </div>

            <main id="main" class="flex min-w-0 flex-1 flex-col gap-5 px-content-x py-content-y">
                @include('partials.two-factor-grace')
                {{ $slot }}
            </main>
        </div>
    </div>

    @persist('toasts')
        <x-ui.toasts />
    @endpersist

    {{-- Announces the new page title after wire:navigate (resources/js/app.js). Persisted, so screen readers keep watching the same region. --}}
    @persist('page-announcer')
        <div id="page-announcer" class="sr-only" aria-live="polite" aria-atomic="true"></div>
    @endpersist
</body>
</html>
