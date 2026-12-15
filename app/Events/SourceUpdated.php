<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Source;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A source's settings changed (cut-over, importable statuses, currency…). Fired after commit; open hires are checked for blockers again.
 */
final readonly class SourceUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Source $source) {}
}
