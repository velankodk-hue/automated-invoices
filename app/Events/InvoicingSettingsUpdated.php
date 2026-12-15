<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The invoicing defaults were saved with a change. Fired after commit; open hires are checked for blockers again.
 */
final readonly class InvoicingSettingsUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable;
}
