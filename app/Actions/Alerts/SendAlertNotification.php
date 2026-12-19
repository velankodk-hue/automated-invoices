<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Alerts\AlertMessage;
use App\Alerts\AlertRecipients;
use App\Enums\AlertCondition;
use App\Enums\AlertKind;
use App\Notifications\AlertNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends one alert notification to everyone who should hear about it, synchronously (never
 * queued: a stuck queue must not swallow its own alert). The in-app notification is stored
 * first; a mail that fails is logged and doesn't stop the others.
 */
final readonly class SendAlertNotification
{
    public function __construct(private AlertRecipients $recipients) {}

    /**
     * @param  list<array<string, int|string|null>>  $contexts
     * @return int the number of people notified
     */
    public function handle(AlertCondition $condition, AlertKind $kind, array $contexts): int
    {
        $notification = new AlertNotification(AlertMessage::build($condition, $kind, $contexts));
        $sent = 0;

        foreach ($this->recipients->for($condition) as ['user' => $user, 'delivery' => $delivery]) {
            try {
                $user->notifyNow($notification, ['database']);
                $sent++;
            } catch (Throwable $exception) {
                // One person's failure must not keep the alert from the others.
                report($exception);
                Log::error('Alert notification could not be stored.', ['condition' => $condition->value, 'user_id' => $user->id, 'exception' => $exception::class]);
            }

            if (! $delivery->sendsMail()) {
                continue;
            }

            try {
                $user->notifyNow($notification, ['mail']);
            } catch (Throwable $exception) {
                // Without the message: a mail transport's error can echo addresses and content.
                Log::warning('Alert mail could not be sent.', [
                    'condition' => $condition->value,
                    'kind' => $kind->value,
                    'user_id' => $user->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        return $sent;
    }
}
