<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Service users (one per source, owning its MCP tokens) are not people: no action that
 * manages people may touch them.
 */
final class ServiceUsers
{
    /**
     * @throws ValidationException
     */
    public static function ensureHuman(User $user, string $errorKey = 'user'): void
    {
        if ($user->isServiceUser()) {
            throw ValidationException::withMessages([$errorKey => __('This is a service account for an import source; it can\'t be managed here.')]);
        }
    }
}
