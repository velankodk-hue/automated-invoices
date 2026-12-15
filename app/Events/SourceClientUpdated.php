<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\SourceClient;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A client's flags changed (may pay by link, ad hoc, excluded). Fired after commit; open hires are checked for blockers again.
 */
final readonly class SourceClientUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public SourceClient $client) {}
}
