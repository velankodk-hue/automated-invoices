<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;

/**
 * Marks one of the user's own notifications read, or all of them. Another user's id is
 * ignored: the query is scoped to the user.
 */
final class MarkNotificationsRead
{
    public function handle(User $user, ?string $notificationId = null): int
    {
        return $user->unreadNotifications()
            ->when($notificationId !== null, static fn ($query) => $query->whereKey($notificationId))
            ->update(['read_at' => now()]);
    }
}
