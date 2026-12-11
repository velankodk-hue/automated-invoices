<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

final readonly class RegenerateRecoveryCodes
{
    public function __construct(private GenerateNewRecoveryCodes $generate) {}

    public function handle(User $user): void
    {
        ($this->generate)($user);

        Audit::record(AuditEvent::RecoveryCodesRegenerated, $user);
    }
}
