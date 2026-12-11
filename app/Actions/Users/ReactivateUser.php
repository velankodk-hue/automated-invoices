<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use Illuminate\Validation\ValidationException;

final class ReactivateUser
{
    /**
     * @throws ValidationException
     */
    public function handle(User $actor, User $user): User
    {
        RoleAssignment::ensureCanManage($actor, $user);

        if ($user->is_active) {
            return $user;
        }

        $user->forceFill(['is_active' => true])->save();

        Audit::record(AuditEvent::UserReactivated, $user, causer: $actor);

        return $user;
    }
}
