<div class="contents">
    <x-ui.page-header :title="__('Notifications')" :subtitle="__('Alerts about imports, drafts and the system. Choose what you hear about in Account → Notifications.')">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('account', ['tab' => 'notifications'])">{{ __('Notification settings') }}</x-ui.button>
            <x-ui.button variant="secondary" wire:click="markAllRead">{{ __('Mark all read') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="flex items-center gap-3">
        <x-ui.toggle id="unread-only" name="unread_only" wire:model.live="unreadOnly" :label="__('Unread only')" />
    </div>

    <x-ui.card :padded="false">
        <ul class="divide-y divide-border">
            @forelse ($this->notifications as $notification)
                @php($message = $this->present($notification))
                <li wire:key="notification-{{ $notification->id }}">
                    <button type="button" wire:click="openNotification('{{ $notification->id }}')" class="flex w-full items-start gap-3 px-4.5 py-3.5 text-left hover:bg-neutral-bg">
                        <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-accent' => $notification->read_at === null, 'bg-transparent' => $notification->read_at !== null]) aria-hidden="true"></span>
                        <span class="min-w-0 flex-1">
                            <span @class(['block', 'font-semibold' => $notification->read_at === null])>{{ $message['title'] }}</span>
                            <span class="block text-sm text-text-muted">{{ $message['body'] }}</span>
                        </span>
                        <x-ui.datetime :value="$notification->created_at" class="shrink-0 text-sm text-text-muted" />
                        @if ($notification->read_at === null)
                            <span class="sr-only">{{ __('Unread') }}</span>
                        @endif
                    </button>
                </li>
            @empty
                <li>
                    <x-ui.empty-state icon="bell" :title="__('No notifications')">{{ __('When something needs attention, it shows up here.') }}</x-ui.empty-state>
                </li>
            @endforelse
        </ul>
    </x-ui.card>

    {{ $this->notifications->links() }}
</div>
