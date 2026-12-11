<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor is managed only on Account → Two-factor, which audits every change
 * and keeps required admins from turning it off. Fortify's own JSON endpoints
 * would bypass both, so they answer 404. The login challenge stays open.
 */
final class BlockFortifyTwoFactorManagement
{
    /** @var list<string> */
    public const array BLOCKED_ROUTES = [
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->routeIs(...self::BLOCKED_ROUTES), 404);

        return $next($request);
    }
}
