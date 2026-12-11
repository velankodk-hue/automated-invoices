<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;

final readonly class ConfirmTwoFactor
{
    public function __construct(private ConfirmTwoFactorAuthentication $confirm) {}

    /**
     * @throws ValidationException when the code doesn't match the secret
     */
    public function handle(User $user, string $code): void
    {
        try {
            ($this->confirm)($user, preg_replace('/\s+/', '', $code) ?? '');
        } catch (ValidationException) {
            throw ValidationException::withMessages(['code' => __('The code is not valid. Check the time on your phone and try the newest code.')]);
        }

        Audit::record(AuditEvent::TwoFactorEnabled, $user);
    }
}
