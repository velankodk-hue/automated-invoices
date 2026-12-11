<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent in the invitee's language (User implements HasLocalePreference).
 */
final class UserInvitation extends Notification
{
    public function __construct(
        public readonly string $token,
        public readonly string $invitedBy,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $days = intdiv((int) config('auth.passwords.invitations.expire'), 60 * 24);

        return (new MailMessage)
            ->subject(__("You've been invited to Automated Invoices"))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__(':inviter has invited you to Automated Invoices, where completed hires become draft invoices in e-conomic.', ['inviter' => $this->invitedBy]))
            ->line(__('Choose a password to activate your account.'))
            ->action(__('Choose a password'), route('invitation.accept', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line(__('This link expires in :days days.', ['days' => $days]))
            ->salutation(__('Automated Invoices'));
    }
}
