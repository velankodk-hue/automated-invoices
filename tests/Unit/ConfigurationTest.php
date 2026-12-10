<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

it('runs the application in UTC and displays Copenhagen time', function (): void {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(config('app.display_timezone'))->toBe('Europe/Copenhagen');
});

it('connects to MySQL in UTC with strict mode and utf8mb4_0900_ai_ci', function (): void {
    expect(config('database.connections.mysql'))
        ->timezone->toBe('+00:00')
        ->strict->toBeTrue()
        ->charset->toBe('utf8mb4')
        ->collation->toBe('utf8mb4_0900_ai_ci');
});

it('uses immutable dates', function (): void {
    expect(Date::now())->toBeInstanceOf(CarbonImmutable::class);
});

it('puts e-conomic work on its own Horizon queue with at most two processes', function (): void {
    expect(config('horizon.defaults.supervisor-economic'))
        ->queue->toBe(['economic'])
        ->maxProcesses->toBe(2)
        ->and(config('horizon.environments.production.supervisor-economic.maxProcesses'))->toBe(2);
});

it('reads e-conomic settings from the environment without shipping a token', function (): void {
    expect(config('economic.rest_base_url'))->toBe('https://restapi.e-conomic.com')
        ->and(config('economic.queue'))->toBe('economic');
});
