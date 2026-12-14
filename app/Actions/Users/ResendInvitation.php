<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\RoleAssignment;
use App\Support\ServiceUsers;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final readonly class ResendInvitation
{
    public function __construct(private SendInvitation $sendInvitation) {}

    /**
     * Only for people who never signed in; everyone else uses "Forgot your password?".
     *
     * @throws ValidationException
     */
    public function handle(User $actor, User $user): void
    {
        ServiceUsers::ensureHuman($user);

        RoleAssignment::ensureCanManage($actor, $user);

        if ($user->last_login_at !== null) {
            throw ValidationException::withMessages(['user' => __('This user has already signed in.')]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['user' => __('Reactivate the user before resending the invitation.')]);
        }

        // Repeated clicks must not flood the invitee's inbox.
        $key = 'resend-invitation:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['user' => __('The invitation was sent several times already. Try again in an hour.')]);
        }

        RateLimiter::hit($key, 3600);

        $this->sendInvitation->handle($user, $actor);

        Audit::record(AuditEvent::InvitationResent, $user, causer: $actor);
    }
}
