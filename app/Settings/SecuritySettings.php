<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

final class SecuritySettings extends Settings
{
    /** Users who can manage users or settings must set up two-factor before using the app. */
    public bool $require_two_factor_for_admins;

    /** Days after account creation before the requirement blocks the app; 0 = straight away. */
    public int $two_factor_grace_days;

    public static function group(): string
    {
        return 'security';
    }
}
