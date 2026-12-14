<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request body over $kilobytes with 413 before anything parses it.
 */
final class LimitRequestSize
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $kilobytes = '2048'): Response
    {
        $limit = (int) $kilobytes * 1024;
        $declared = $request->headers->get('Content-Length');

        if ((is_numeric($declared) && (int) $declared > $limit) || strlen((string) $request->getContent()) > $limit) {
            abort(413, sprintf('The request is larger than %d KB.', (int) $kilobytes));
        }

        return $next($request);
    }
}
