<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Permission;
use App\Models\User;
use App\Settings\SecuritySettings;

/**
 * Who must set up two-factor before using the app: anyone who can manage users
 * or settings (super admins too), while the Security setting is on.
 */
final readonly class TwoFactorRequirement
{
    public function __construct(private SecuritySettings $settings) {}

    public function appliesTo(User $user): bool
    {
        return $this->settings->require_two_factor_for_admins
            && ($user->can(Permission::UsersManage->value) || $user->can(Permission::SettingsManage->value));
    }

    public function blocks(User $user): bool
    {
        return $this->appliesTo($user) && ! $user->hasTwoFactorEnabled();
    }
}
