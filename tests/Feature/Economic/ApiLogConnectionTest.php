<?php

declare(strict_types=1);

use App\Models\ApiLog;
use App\Models\BillableItem;
use App\Services\Economic\Support\ApiLogger;
use Illuminate\Support\Facades\DB;

it('keeps an API log written inside a transaction that rolls back', function (): void {
    try {
        DB::transaction(function (): void {
            BillableItem::factory()->create();
            app(ApiLogger::class)->record('POST', '/invoices/drafts', '{"a":1}', 500, 12, null, null, 'Server error', null, null, []);

            throw new RuntimeException('The business transaction fails.');
        });
    } catch (RuntimeException) {
        // Expected: the surrounding work rolls back.
    }

    expect(BillableItem::query()->count())->toBe(0)
        ->and(ApiLog::query()->where('endpoint', '/invoices/drafts')->count())->toBe(1);
});

it('writes API logs on the logs connection and reads their user from the default one', function (): void {
    $user = App\Models\User::factory()->create();
    $log = ApiLog::factory()->create(['user_id' => $user->id]);

    expect($log->getConnectionName())->toBe('logs')
        ->and(ApiLog::query()->with('user')->findOrFail($log->id)->user?->is($user))->toBeTrue();
});
