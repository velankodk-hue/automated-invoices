<?php

declare(strict_types=1);

namespace App\Alerts;

use App\Enums\AlertCondition;
use App\Enums\AlertDelivery;
use App\Models\User;
use App\Models\UserAlertPreference;
use Illuminate\Support\Facades\Gate;

/**
 * Who hears about a condition and how: active people (never a source's service user) who
 * hold the condition's permission (super admins hold every one), by their own choice or the
 * condition's default.
 */
final class AlertRecipients
{
    /**
     * @return list<array{user: User, delivery: AlertDelivery}>
     */
    public function for(AlertCondition $condition): array
    {
        $preferences = UserAlertPreference::query()
            ->where('condition', $condition)
            ->pluck('delivery', 'user_id');

        $recipients = [];

        foreach (User::query()->humans()->where('is_active', true)->with(['roles.permissions', 'permissions'])->orderBy('id')->get() as $user) {
            if (! Gate::forUser($user)->allows($condition->permission()->value)) {
                continue;
            }

            $delivery = $preferences->get($user->id) ?? $condition->defaultDelivery();

            if ($delivery !== AlertDelivery::Off) {
                $recipients[] = ['user' => $user, 'delivery' => $delivery];
            }
        }

        return $recipients;
    }

    public static function deliveryFor(User $user, AlertCondition $condition): AlertDelivery
    {
        $stored = UserAlertPreference::query()->where('user_id', $user->id)->where('condition', $condition)->value('delivery');

        return $stored instanceof AlertDelivery ? $stored : $condition->defaultDelivery();
    }
}
