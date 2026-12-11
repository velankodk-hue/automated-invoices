<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Settings\SecuritySettings;
use App\Support\Audit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateSecuritySettings
{
    public function __construct(private SecuritySettings $settings) {}

    /**
     * @throws AuthorizationException when $actor is not a super admin
     */
    public function handle(User $actor, bool $requireTwoFactorForAdmins): void
    {
        Gate::forUser($actor)->authorize('manageSecuritySettings');

        if ($this->settings->require_two_factor_for_admins === $requireTwoFactorForAdmins) {
            return;
        }

        $this->settings->require_two_factor_for_admins = $requireTwoFactorForAdmins;
        $this->settings->save();

        Audit::record(AuditEvent::SecuritySettingsChanged, properties: ['require_two_factor_for_admins' => $requireTwoFactorForAdmins], causer: $actor);
    }
}
