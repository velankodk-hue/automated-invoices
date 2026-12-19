<?php

declare(strict_types=1);

namespace App\Livewire\Navigation;

use App\Actions\Notifications\MarkNotificationsRead;
use App\Alerts\AlertMessage;
use App\Models\User;
use App\Support\Navigation\NavigateRequest;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The bell: unread count and the latest notifications. One sits in the persisted sidebar
 * (rendered once per full page load) and one in the mobile top bar. The count follows by a
 * 60-second poll while it is visible (Livewire pauses polls in hidden tabs) and by
 * notifications-changed / page-changed; the list is only loaded while the panel is open.
 */
final class NotificationBell extends Component
{
    public const int LATEST = 10;

    /** In the persisted sidebar, whose HTML in a navigate response is thrown away. */
    #[Locked]
    public bool $persisted = false;

    #[Locked]
    public bool $dark = false;

    public bool $open = false;

    #[On('notifications-changed')]
    #[On('page-changed')]
    public function refreshCount(): void {}

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function openNotification(string $id, MarkNotificationsRead $markRead): void
    {
        $notification = $this->actor()->notifications()->whereKey($id)->first();

        if (! $notification instanceof DatabaseNotification) {
            return;
        }

        $markRead->handle($this->actor(), $notification->id);
        $this->dispatch('notifications-changed');
        $this->redirect(AlertMessage::render($notification->data)['url'], navigate: true);
    }

    public function markAllRead(MarkNotificationsRead $markRead): void
    {
        $markRead->handle($this->actor());
        $this->dispatch('notifications-changed');
    }

    public function render(): View
    {
        $skip = $this->persisted && NavigateRequest::is(request());

        return view('livewire.navigation.notification-bell', [
            'unread' => $skip ? 0 : $this->actor()->unreadNotifications()->count(),
            'latest' => $this->open ? $this->latest() : [],
        ]);
    }

    /**
     * @return list<array{id: string, title: string, body: string, read: bool, at: CarbonImmutable|null}>
     */
    private function latest(): array
    {
        return array_values($this->actor()->notifications()->latest()->limit(self::LATEST)->get()
            ->map(static function (DatabaseNotification $notification): array {
                $message = AlertMessage::render($notification->data);

                return [
                    'id' => $notification->id,
                    'title' => $message['title'],
                    'body' => $message['body'],
                    'read' => $notification->read_at !== null,
                    'at' => $notification->created_at === null ? null : CarbonImmutable::instance($notification->created_at),
                ];
            })->all());
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
