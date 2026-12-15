<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * e-conomic was connected, its token replaced, disconnected, tested OK, or its currencies changed. Fired after commit; open hires are checked for blockers again.
 */
final readonly class EconomicConnectionChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public string $reason) {}
}
