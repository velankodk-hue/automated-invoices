<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

/**
 * The deployed commit, for Sentry's release when SENTRY_RELEASE isn't set: read from .git
 * (HEAD, then the branch ref or packed-refs), never by running git. Null without a checkout.
 */
final class GitRelease
{
    public static function current(?string $basePath = null): ?string
    {
        $git = ($basePath ?? base_path()).'/.git';
        $head = @file_get_contents($git.'/HEAD');

        if (! is_string($head)) {
            return null;
        }

        $head = trim($head);

        if (preg_match('/^[0-9a-f]{40}$/', $head) === 1) {
            return substr($head, 0, 12);
        }

        if (preg_match('#^ref: (refs/[^\s]+)$#', $head, $match) !== 1) {
            return null;
        }

        $ref = @file_get_contents($git.'/'.$match[1]);

        if (is_string($ref) && preg_match('/^[0-9a-f]{40}/', trim($ref)) === 1) {
            return substr(trim($ref), 0, 12);
        }

        $packed = @file_get_contents($git.'/packed-refs');

        if (is_string($packed) && preg_match('/^([0-9a-f]{40}) '.preg_quote($match[1], '/').'$/m', $packed, $line) === 1) {
            return substr($line[1], 0, 12);
        }

        return null;
    }
}
