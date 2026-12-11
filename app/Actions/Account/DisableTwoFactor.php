<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

final readonly class DisableTwoFactor
{
    public function __construct(private DisableTwoFactorAuthentication $disable) {}

    public function handle(User $user): void
    {
        $wasEnabled = $user->hasTwoFactorEnabled();

        ($this->disable)($user);

        if ($wasEnabled) {
            Audit::record(AuditEvent::TwoFactorDisabled, $user);
        }
    }
}
