<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

it('talks to MySQL in UTC, strict mode and utf8mb4_0900_ai_ci', function (): void {
    $session = DB::selectOne('SELECT @@session.time_zone AS time_zone, @@session.sql_mode AS sql_mode, @@collation_connection AS collation');

    expect($session->time_zone)->toBe('+00:00')
        ->and($session->sql_mode)->toContain('STRICT_TRANS_TABLES')
        ->and($session->collation)->toBe('utf8mb4_0900_ai_ci');
});
