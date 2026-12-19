<?php

declare(strict_types=1);

use App\Support\Monitoring\GitRelease;

function gitCheckout(string $head, array $files = []): string
{
    $base = sys_get_temp_dir().'/git-release-'.bin2hex(random_bytes(4));
    mkdir($base.'/.git/refs/heads', 0777, true);
    file_put_contents($base.'/.git/HEAD', $head);

    foreach ($files as $path => $contents) {
        file_put_contents($base.'/.git/'.$path, $contents);
    }

    return $base;
}

it('reads the commit of the checked-out branch', function (): void {
    $base = gitCheckout("ref: refs/heads/main\n", ['refs/heads/main' => str_repeat('a1', 20)."\n"]);

    expect(GitRelease::current($base))->toBe('a1a1a1a1a1a1');
});

it('reads a detached head', function (): void {
    expect(GitRelease::current(gitCheckout(str_repeat('b2', 20))))->toBe('b2b2b2b2b2b2');
});

it('finds a packed branch', function (): void {
    $base = gitCheckout('ref: refs/heads/main', ['packed-refs' => "# pack-refs\n".str_repeat('c3', 20)." refs/heads/main\n"]);

    expect(GitRelease::current($base))->toBe('c3c3c3c3c3c3');
});

it('has no release without a checkout', function (): void {
    expect(GitRelease::current(sys_get_temp_dir().'/no-such-checkout'))->toBeNull();
});
