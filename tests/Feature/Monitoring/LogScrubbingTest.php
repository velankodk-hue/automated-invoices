<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;

/**
 * Writes through the configured "single" channel (scrubbed by its tap) into a temporary file.
 */
function loggedLine(Closure $write): string
{
    $path = storage_path('logs/scrub-test-'.Str::random(8).'.log');
    config(['logging.channels.scrub_test' => [...config('logging.channels.single'), 'path' => $path]]);

    $write(Log::channel('scrub_test'));
    $line = (string) file_get_contents($path);
    unlink($path);

    return $line;
}

it('keeps tokens and personal data out of the log', function (): void {
    $line = loggedLine(fn (Psr\Log\LoggerInterface $log) => $log->warning('Call failed for client@example.test with Bearer 9|plain-token', [
        'token' => 'secret-token-value',
        'payload' => ['hire' => ['booker' => ['name' => 'Booker Secret']]],
        'passenger_name' => 'Passenger Secret',
        'ref' => 'H1699',
    ]));

    expect($line)
        ->not->toContain('client@example.test')
        ->not->toContain('plain-token')
        ->not->toContain('secret-token-value')
        ->not->toContain('Booker Secret')
        ->not->toContain('Passenger Secret')
        ->toContain('H1699');
});

it('logs an exception without its query values or call arguments', function (): void {
    $exception = new Illuminate\Database\QueryException('mysql', 'update users set phone = ? where email = ?', ['+4512345678', 'person@example.test'], new PDOException('Data too long'));

    $line = loggedLine(fn (Psr\Log\LoggerInterface $log) => $log->error('Saving failed.', ['exception' => $exception]));

    expect($line)
        ->not->toContain('+4512345678')
        ->not->toContain('person@example.test')
        ->toContain('update users set phone = ? where email = ?');
});
