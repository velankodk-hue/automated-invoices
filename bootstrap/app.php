<?php

declare(strict_types=1);

use App\Http\Controllers\HealthCheckController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceFullRedirectOnNavigate;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Stateless (no session or cookies), outside the web group; token-protected in the controller.
        then: static function (): void {
            // Not throttled: the limiter needs the cache, and the report must still answer when
            // the cache is down. A random 64-character token can't be guessed by retrying.
            Route::get('/health', HealthCheckController::class)->name('health');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            ForceFullRedirectOnNavigate::class,
            SetLocale::class,
            EnsureUserIsActive::class,
        ]);

        // Ahead of the auth middleware (which the priority list otherwise moves in front of it),
        // so it also turns their redirects into full page loads; still after the session starts.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ForceFullRedirectOnNavigate::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Reports to Sentry only when SENTRY_LARAVEL_DSN is set; SentryScrubber cleans every event.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
