<div
    class="relative flex"
    wire:poll.60s.visible
    x-data
    x-on:keydown.escape="$wire.open && ($event.stopPropagation(), $wire.close())"
    x-on:click.outside="$wire.open && $wire.close()"
>
    <button
        type="button"
        wire:click="toggle"
        aria-haspopup="dialog"
        aria-expanded="{{ $open ? 'true' : 'false' }}"
        aria-controls="notification-panel-{{ $persisted ? 'sidebar' : 'top' }}"
        aria-label="{{ $unread > 0 ? trans_choice(':count unread notification|:count unread notifications', $unread, ['count' => $unread]) : __('Notifications') }}"
        title="{{ __('Notifications') }}"
        @class([
            'relative inline-flex size-control items-center justify-center rounded-control transition-colors',
            'text-ink-text hover:bg-ink-raised hover:text-white' => $dark,
            'text-text-muted hover:bg-neutral-bg hover:text-text' => ! $dark,
        ])
    >
        @svg('heroicon-o-bell', 'size-5', ['aria-hidden' => 'true'])
        @if ($unread > 0)
            <span class="absolute -top-1 -right-1" aria-hidden="true"><x-ui.badge :count="$unread > 99 ? '99+' : $unread" variant="danger" /></span>
        @endif
    </button>

    @if ($open)
        <div
            id="notification-panel-{{ $persisted ? 'sidebar' : 'top' }}"
            role="dialog"
            aria-label="{{ __('Notifications') }}"
            @class([
                'absolute top-full z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-control border border-border bg-surface text-text',
                'left-0' => $persisted,
                'right-0' => ! $persisted,
            ])
        >
            <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-2.5">
                <span class="font-semibold">{{ __('Notifications') }}</span>
                @if ($unread > 0)
                    <button type="button" wire:click="markAllRead" class="text-sm text-accent hover:underline">{{ __('Mark all read') }}</button>
                @endif
            </div>

            <ul class="max-h-96 divide-y divide-border overflow-y-auto">
                @forelse ($latest as $notification)
                    <li wire:key="notification-{{ $notification['id'] }}">
                        <button type="button" wire:click="openNotification('{{ $notification['id'] }}')" class="flex w-full gap-2.5 px-4 py-3 text-left hover:bg-neutral-bg">
                            <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-accent' => ! $notification['read'], 'bg-transparent' => $notification['read']]) aria-hidden="true"></span>
                            <span class="min-w-0 flex-1">
                                <span @class(['block text-sm', 'font-semibold' => ! $notification['read']])>{{ $notification['title'] }}</span>
                                <span class="block truncate text-sm text-text-muted">{{ $notification['body'] }}</span>
                                <x-ui.datetime :value="$notification['at']" class="text-xs text-text-muted" />
                                @unless ($notification['read'])
                                    <span class="sr-only">{{ __('Unread') }}</span>
                                @endunless
                            </span>
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-text-muted">{{ __('No notifications yet.') }}</li>
                @endforelse
            </ul>

            <div class="border-t border-border px-4 py-2.5 text-sm">
                <x-ui.link :href="route('notifications')" class="text-accent hover:underline">{{ __('See all notifications') }}</x-ui.link>
            </div>
        </div>
    @endif
</div>
