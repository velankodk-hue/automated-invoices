<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\MerchantChargeDecision;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A merchant-charge decision was recorded or changed. Fired after commit; open hires are checked for blockers again.
 */
final readonly class MerchantChargeDecided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public MerchantChargeDecision $decision) {}
}
