<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Fires on password login, after the two-factor challenge and after accepting an invitation.
 */
final readonly class RecordSuccessfulLogin
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        Audit::record(AuditEvent::LoggedIn, $event->user, ['ip' => $this->request->ip()], causer: $event->user);
    }
}
