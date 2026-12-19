<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Alerts\AlertMessage;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An alert opened, a reminder or an all clear (SendAlertNotification). Not queued on purpose:
 * the queue-stuck alert must not wait in the queue it reports. The bell stores the message as
 * translation keys; the mail is rendered in the reader's language (HasLocalePreference).
 */
final class AlertNotification extends Notification
{
    /**
     * @param  array{condition: string, kind: string, title_key: string, title_params: array<string, int|string>, title_count: int|null, body_key: string, body_params: array<string, int|string>, url: string}  $message
     */
    public function __construct(public readonly array $message) {}

    /**
     * The channels are chosen per person by SendAlertNotification (notifyNow with channels).
     *
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{condition: string, kind: string, title_key: string, title_params: array<string, int|string>, title_count: int|null, body_key: string, body_params: array<string, int|string>, url: string}
     */
    public function toArray(User $notifiable): array
    {
        return $this->message;
    }

    public function toMail(User $notifiable): MailMessage
    {
        $rendered = AlertMessage::render($this->message);

        return (new MailMessage)
            ->subject($rendered['title'])
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($rendered['title'])
            ->line($rendered['body'])
            ->action(__('Open'), $rendered['url'])
            ->line(__('You get this email because of your notification settings in Account → Notifications.'))
            ->salutation(__('Automated Invoices'));
    }
}
