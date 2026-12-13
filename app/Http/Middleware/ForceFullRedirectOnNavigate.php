<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Navigation\NavigateRequest;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * wire:navigate fetches pages with fetch(), which follows a redirect silently and swaps the
 * target into the current shell. For the redirects that matter here (a deactivated user sent
 * to login, an administrator without two-factor sent to Account → Two-factor, an expired
 * session) the browser must load the target for real, so the persisted sidebar, Alpine state
 * and the stale CSRF token are dropped. A navigate request therefore gets a tiny page whose
 * script replaces the location instead of the redirect; normal requests are untouched.
 */
final class ForceFullRedirectOnNavigate
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! NavigateRequest::is($request) || ! $response->isRedirection()) {
            return $response;
        }

        $target = $response->headers->get('Location');

        // window.location.replace() would run a javascript: URL that a real redirect ignores, and
        // browsers strip leading spaces and tabs that parse_url() doesn't. So only an absolute
        // http(s) URL or a same-site path (one slash, not // or /\) is turned into a script.
        if (! is_string($target) || preg_match('#^(https?://|/(?![/\\\\]))#i', $target) !== 1) {
            return $response;
        }

        $fullRedirect = response()->view('navigate-redirect', ['url' => $target]);
        $fullRedirect->headers->set('Cache-Control', 'no-store, private');

        // Keep the session cookie and anything else the redirect set (logout regenerates the session).
        foreach ($response->headers->getCookies() as $cookie) {
            $fullRedirect->headers->setCookie($cookie);
        }

        return $fullRedirect;
    }
}
