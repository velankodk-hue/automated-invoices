<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Settings\SecuritySettings;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class UpdateSecuritySettings
{
    public const int MAX_GRACE_DAYS = 90;

    public function __construct(private SecuritySettings $settings) {}

    /**
     * @throws AuthorizationException when $actor is not a super admin
     * @throws ValidationException under "twoFactorGraceDays"
     */
    public function handle(User $actor, bool $requireTwoFactorForAdmins, int $twoFactorGraceDays): void
    {
        Gate::forUser($actor)->authorize('manageSecuritySettings');

        Validator::make(['twoFactorGraceDays' => $twoFactorGraceDays], [
            'twoFactorGraceDays' => ['required', 'integer', 'min:0', 'max:'.self::MAX_GRACE_DAYS],
        ])->validate();

        $old = [
            'require_two_factor_for_admins' => $this->settings->require_two_factor_for_admins,
            'two_factor_grace_days' => $this->settings->two_factor_grace_days,
        ];
        $new = [
            'require_two_factor_for_admins' => $requireTwoFactorForAdmins,
            'two_factor_grace_days' => $twoFactorGraceDays,
        ];
        $changed = array_keys(array_filter($new, static fn (bool|int $value, string $key): bool => $old[$key] !== $value, ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            return;
        }

        $this->settings->require_two_factor_for_admins = $requireTwoFactorForAdmins;
        $this->settings->two_factor_grace_days = $twoFactorGraceDays;
        $this->settings->save();

        Audit::record(AuditEvent::SecuritySettingsChanged, properties: [
            'old' => array_intersect_key($old, array_flip($changed)),
            'new' => array_intersect_key($new, array_flip($changed)),
        ], causer: $actor);
    }
}
