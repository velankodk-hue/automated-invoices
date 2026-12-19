<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Alerts\EvaluateAlertsWithoutScheduler;
use App\Actions\Operations\CheckSystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /health for uptime monitoring (beyond /up): the database, cache, queues, scheduler and
 * e-conomic connection, as JSON without secrets. Needs HEALTH_CHECK_TOKEN as a bearer token;
 * without a configured token the endpoint doesn't exist (404). 503 when a check fails.
 */
final class HealthCheckController extends Controller
{
    public function __invoke(Request $request, CheckSystemHealth $check, EvaluateAlertsWithoutScheduler $alerts): JsonResponse
    {
        $token = config('operations.health_token');

        abort_unless(is_string($token) && $token !== '', 404);

        $given = $request->bearerToken();

        if (! is_string($given) || ! hash_equals($token, $given)) {
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $health = $check->handle();
        $alerts->handle($health);

        $report = $health->toPublicArray();

        return response()->json($report, $report['status'] === 'fail' ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
