<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;

/**
 * Creates a fresh invitation token (replacing any earlier one) and mails the link.
 */
final class SendInvitation
{
    public function handle(User $user, User $invitedBy): void
    {
        /** @var PasswordBroker $broker */
        $broker = Password::broker('invitations');

        $user->notify(new UserInvitation($broker->createToken($user), $invitedBy->name));
    }
}
