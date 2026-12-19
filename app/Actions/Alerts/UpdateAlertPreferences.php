<?php

declare(strict_types=1);

namespace App\Actions\Alerts;

use App\Enums\AlertCondition;
use App\Enums\AlertDelivery;
use App\Enums\AuditEvent;
use App\Models\User;
use App\Models\UserAlertPreference;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A person's own choice per alert condition (Account → Notifications): off, in app, or in app
 * and by email. Only conditions the person may hear about can be set; a choice equal to the
 * default is stored as no row, so a changed default reaches everyone who never chose.
 */
final class UpdateAlertPreferences
{
    /**
     * The conditions this person can hear about (their permission allows it).
     *
     * @return list<AlertCondition>
     */
    public static function conditionsFor(User $user): array
    {
        return array_values(array_filter(AlertCondition::cases(), static fn (AlertCondition $condition): bool => Gate::forUser($user)->allows($condition->permission()->value)));
    }

    /**
     * @param  array<array-key, mixed>  $deliveries  condition value => delivery value, straight from the form
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $deliveries): void
    {
        $allowed = array_map(static fn (AlertCondition $condition): string => $condition->value, self::conditionsFor($user));

        Validator::make(['deliveries' => $deliveries], [
            'deliveries' => ['array:'.implode(',', $allowed)],
            'deliveries.*' => ['required', 'string', Rule::enum(AlertDelivery::class)],
        ])->validate();

        $changes = [];

        DB::transaction(function () use ($user, $deliveries, &$changes): void {
            $stored = UserAlertPreference::query()->where('user_id', $user->id)->lockForUpdate()->get()->keyBy(static fn (UserAlertPreference $row): string => $row->condition->value);

            foreach ($deliveries as $value => $deliveryValue) {
                $condition = AlertCondition::from((string) $value);
                $delivery = AlertDelivery::from((string) $deliveryValue);
                $old = $stored->get($condition->value)->delivery ?? $condition->defaultDelivery();

                if ($old === $delivery) {
                    continue;
                }

                $changes[$condition->value] = $old->value.' → '.$delivery->value;

                if ($delivery === $condition->defaultDelivery()) {
                    UserAlertPreference::query()->where('user_id', $user->id)->where('condition', $condition)->delete();
                } else {
                    UserAlertPreference::query()->updateOrCreate(['user_id' => $user->id, 'condition' => $condition], ['delivery' => $delivery]);
                }
            }
        });

        if ($changes !== []) {
            Audit::record(AuditEvent::AlertPreferencesChanged, $user, $changes, $user);
        }
    }
}
