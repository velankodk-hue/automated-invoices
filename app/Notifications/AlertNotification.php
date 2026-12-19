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
            ->line($this->plain($rendered['title']))
            ->line($this->plain($rendered['body']))
            ->action(__('Open'), $this->absolute($rendered['url']))
            ->line(__('You get this email because of your notification settings in Account → Notifications.'))
            ->salutation(__('Automated Invoices'));
    }

    /**
     * Stored links are paths, so an alert raised while the uptime monitor called /health
     * doesn't link to the host it called; mail gets the app's own address.
     */
    private function absolute(string $url): string
    {
        return str_starts_with($url, '/') ? rtrim((string) config('app.url'), '/').$url : $url;
    }

    /** Hire refs and source names come from the sources: no Markdown links or formatting. */
    private function plain(string $text): string
    {
        // < and > are already HTML-escaped by the mail template.
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+!|~])/', '\\\\$1', $text);
    }
}
