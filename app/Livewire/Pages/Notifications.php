<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Notifications\MarkNotificationsRead;
use App\Alerts\AlertMessage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every notification of the signed-in person, newest first (the bell shows the latest 10).
 */
final class Notifications extends Component
{
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Url(except: false)]
    public bool $unreadOnly = false;

    public function updatedUnreadOnly(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications(): LengthAwarePaginator
    {
        return $this->actor()->notifications()
            ->when($this->unreadOnly, static fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->paginate(self::PER_PAGE);
    }

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function present(DatabaseNotification $notification): array
    {
        $message = AlertMessage::render($notification->data);

        return ['title' => $message['title'], 'body' => $message['body'], 'url' => $message['url']];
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
        unset($this->notifications);
        $this->dispatch('notifications-changed');
    }

    public function render(): View
    {
        return view('livewire.pages.notifications')->title(__('Notifications'));
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
