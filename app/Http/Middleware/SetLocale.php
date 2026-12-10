<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in users get their saved language; guests get the one they picked on the login page.
 */
final class SetLocale
{
    public const string SESSION_KEY = 'locale';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->resolve($request)->value);

        return $next($request);
    }

    private function resolve(Request $request): Locale
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user->locale;
        }

        $fromSession = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        return is_string($fromSession) ? (Locale::tryFrom($fromSession) ?? Locale::default()) : Locale::default();
    }
}
