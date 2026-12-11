<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

final class SecuritySettings extends Settings
{
    /** Users who can manage users or settings must set up two-factor before using the app. */
    public bool $require_two_factor_for_admins;

    public static function group(): string
    {
        return 'security';
    }
}
