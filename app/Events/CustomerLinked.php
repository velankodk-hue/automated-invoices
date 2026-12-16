<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\CustomerMapping;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A client was linked (or relinked) to an e-conomic customer. Fired after commit; the client's open hires are checked for blockers again.
 */
final readonly class CustomerLinked implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public CustomerMapping $mapping) {}
}
