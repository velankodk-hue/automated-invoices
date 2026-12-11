<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\TwoFactorRequirement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends administrators without two-factor to Account → Two-factor until they set it up.
 * Applied to the app routes except Account, so they can always reach the setup.
 */
final readonly class RequireTwoFactor
{
    public function __construct(private TwoFactorRequirement $requirement) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $this->requirement->blocks($user)) {
            return redirect()->route('account', ['tab' => 'two-factor']);
        }

        return $next($request);
    }
}
