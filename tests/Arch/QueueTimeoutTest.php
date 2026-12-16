<?php

declare(strict_types=1);

use Illuminate\Queue\Attributes\Timeout;
use Symfony\Component\Finder\Finder;

/*
 * A job that runs longer than its connection's retry_after is handed to a second worker while
 * the first is still running (phase 7b found the re-check at 900 s against 90 s). Every job's
 * timeout, and every Horizon supervisor's, must stay below retry_after. A job without its own
 * timeout runs under the supervisor's, so the longest supervisor timeout counts for it.
 */

/**
 * @return array<string, mixed>
 */
function queueTimeoutConfig(string $file): array
{
    /** @var array<string, mixed> $config */
    $config = require dirname(__DIR__, 2).'/config/'.$file.'.php';

    return $config;
}

/**
 * @return array<string, int> connection name => retry_after
 */
function queueRetryAfter(): array
{
    /** @var array<string, array<string, mixed>> $connections */
    $connections = queueTimeoutConfig('queue')['connections'];

    return array_map(
        static fn (array $connection): int => (int) $connection['retry_after'],
        array_filter($connections, static fn (array $connection): bool => isset($connection['retry_after'])),
    );
}

/**
 * @return array<string, array{connection: string, timeout: int}>
 */
function horizonSupervisors(): array
{
    /** @var array<string, array{connection: string, timeout: int}> $supervisors */
    $supervisors = queueTimeoutConfig('horizon')['defaults'];

    return $supervisors;
}

/**
 * @return list<class-string>
 */
function jobClasses(): array
{
    $classes = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__, 2).'/app/Jobs')->name('*.php') as $file) {
        $classes[] = 'App\\Jobs\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
    }

    sort($classes);

    /** @var list<class-string> $classes */
    return $classes;
}

function jobTimeout(string $class): ?int
{
    $reflection = new ReflectionClass($class);

    foreach ($reflection->getAttributes(Timeout::class) as $attribute) {
        return $attribute->newInstance()->timeout;
    }

    $default = $reflection->getDefaultProperties()['timeout'] ?? null;

    return is_int($default) ? $default : null;
}

it('keeps every Horizon supervisor timeout below its connection\'s retry_after', function (): void {
    $retryAfter = queueRetryAfter();

    foreach (horizonSupervisors() as $name => $supervisor) {
        expect($retryAfter)->toHaveKey($supervisor['connection'])
            ->and($supervisor['timeout'])->toBeLessThan($retryAfter[$supervisor['connection']], $name);
    }
});

it('keeps every job\'s timeout below retry_after on every connection', function (string $class): void {
    $smallestRetryAfter = min(queueRetryAfter());
    $longestSupervisor = max(array_column(horizonSupervisors(), 'timeout'));
    $timeout = jobTimeout($class) ?? $longestSupervisor;

    expect($timeout)->toBeLessThan($smallestRetryAfter, $class.' runs up to '.$timeout.' s');
})->with(jobClasses());
