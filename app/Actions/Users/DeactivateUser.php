<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use App\Support\ServiceUsers;
use App\Support\SuperAdminGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeactivateUser
{
    /**
     * The user is signed out on their next request (EnsureUserIsActive), and their
     * other sessions are removed now.
     *
     * @throws ValidationException
     */
    public function handle(User $actor, User $user): User
    {
        ServiceUsers::ensureHuman($user);

        if ($actor->is($user)) {
            throw ValidationException::withMessages(['user' => __("You can't deactivate your own account.")]);
        }

        RoleAssignment::ensureCanManage($actor, $user);

        if (! $user->is_active) {
            return $user;
        }

        SuperAdminGuard::whileKeepingOne($user, function () use ($user): void {
            $user->forceFill(['is_active' => false, 'remember_token' => null])->save();
            // Ends database-stored sessions at once. With other session drivers this
            // finds nothing, and EnsureUserIsActive logs them out on their next request.
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
        });

        Audit::record(AuditEvent::UserDeactivated, $user, causer: $actor);

        return $user;
    }
}
