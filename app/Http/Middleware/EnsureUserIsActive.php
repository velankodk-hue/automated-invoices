<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user deactivated while signed in is logged out on their next request,
 * Livewire updates included.
 */
final class EnsureUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ($user->is_active && ! $user->isServiceUser())) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = __('This account has been deactivated.');

        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(401, $message);
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
