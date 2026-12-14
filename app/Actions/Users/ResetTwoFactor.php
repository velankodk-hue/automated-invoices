<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use App\Support\ServiceUsers;
use Illuminate\Validation\ValidationException;

final class ResetTwoFactor
{
    /**
     * Clears two-factor so the user sets it up again, e.g. after losing their phone.
     *
     * @throws ValidationException
     */
    public function handle(User $actor, User $user): User
    {
        ServiceUsers::ensureHuman($user);

        RoleAssignment::ensureCanManage($actor, $user);

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Audit::record(AuditEvent::TwoFactorReset, $user, causer: $actor);

        return $user;
    }
}
