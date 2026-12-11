<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ItemStatus;
use RuntimeException;

/**
 * Someone else changed the item's status first (e.g. two jobs on one item); this attempt lost.
 */
final class StaleStatusTransition extends RuntimeException
{
    public static function expected(string $externalRef, ItemStatus $from, ItemStatus $to): self
    {
        return new self(sprintf('Item %s is no longer %s, so it was not moved to %s.', $externalRef, $from->value, $to->value));
    }
}
