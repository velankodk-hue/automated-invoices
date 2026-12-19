<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Models\User;
use App\Settings\RetentionSettings;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Data retention (settings.manage), audited. Switching redaction on is irreversible
 * for every payload it reaches, so the screen asks for the password first.
 */
final readonly class UpdateRetentionSettings
{
    /** @var array<string, array{0: int, 1: int}> field => [min, max] */
    public const array RANGES = [
        'api_logs_days' => [30, 3650],
        'failed_jobs_days' => [1, 365],
        'notifications_days' => [7, 3650],
        'redaction_after_months' => [1, 120],
    ];

    public const array FLAGS = ['api_logs_enabled', 'failed_jobs_enabled', 'notifications_enabled', 'redaction_enabled'];

    public function __construct(private RetentionSettings $settings) {}

    /**
     * Whether saving $values would switch redaction on (the screen's password step-up).
     *
     * @param  array<array-key, mixed>  $values
     */
    public function turnsRedactionOn(array $values): bool
    {
        return ! $this->settings->redaction_enabled && ($values['redaction_enabled'] ?? false) === true;
    }

    /**
     * @param  array<array-key, mixed>  $values  straight from the form; validated here
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, array $values): void
    {
        Gate::forUser($actor)->authorize(Permission::SettingsManage->value);

        $rules = [];

        foreach (self::RANGES as $field => [$min, $max]) {
            $rules[$field] = ['required', 'integer', 'min:'.$min, 'max:'.$max];
        }

        foreach (self::FLAGS as $flag) {
            $rules[$flag] = ['required', 'boolean'];
        }

        $valid = Validator::make($values, $rules)->validate();

        $old = [];
        $new = [];

        foreach ([...array_keys(self::RANGES), ...self::FLAGS] as $field) {
            $value = in_array($field, self::FLAGS, true) ? (bool) $valid[$field] : (int) $valid[$field];

            if ($this->settings->{$field} !== $value) {
                $old[$field] = $this->settings->{$field};
                $new[$field] = $value;
                $this->settings->{$field} = $value;
            }
        }

        if ($new === []) {
            return;
        }

        $this->settings->save();

        Audit::record(AuditEvent::RetentionSettingsChanged, properties: ['old' => $old, 'new' => $new], causer: $actor);
    }
}
