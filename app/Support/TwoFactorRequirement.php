<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;
use App\Settings\SecuritySettings;
use Carbon\CarbonImmutable;

/**
 * Who must set up two-factor before using the app: anyone who can manage users or
 * settings (super admins too), while the Security setting is on. A new account has a
 * grace period (Security → grace days, counted from account creation) before it is blocked.
 */
final readonly class TwoFactorRequirement
{
    public function __construct(private SecuritySettings $settings) {}

    public function appliesTo(User $user): bool
    {
        return $this->settings->require_two_factor_for_admins
            && ! $user->isServiceUser()
            && ($user->can(Permission::UsersManage->value) || $user->can(Permission::SettingsManage->value));
    }

    public function blocks(User $user): bool
    {
        return $this->appliesTo($user) && ! $user->hasTwoFactorEnabled() && ! $this->withinGracePeriod($user);
    }

    /**
     * Required, not set up yet, but still allowed in: show the reminder banner.
     */
    public function inGracePeriod(User $user): bool
    {
        return $this->appliesTo($user) && ! $user->hasTwoFactorEnabled() && $this->withinGracePeriod($user);
    }

    /**
     * When the grace period ends for this user; null when there is none.
     */
    public function graceEndsAt(User $user): ?CarbonImmutable
    {
        $days = max(0, $this->settings->two_factor_grace_days);

        if ($days === 0 || $user->created_at === null) {
            return null;
        }

        return CarbonImmutable::instance($user->created_at)->addDays($days);
    }

    private function withinGracePeriod(User $user): bool
    {
        $endsAt = $this->graceEndsAt($user);

        return $endsAt instanceof CarbonImmutable && $endsAt->isFuture();
    }
}
