<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ItemStatus;
use LogicException;

/**
 * The item lifecycle (ItemStatus::allowedTransitions) does not allow this change.
 */
final class InvalidStatusTransition extends LogicException
{
    public static function between(string $externalRef, ItemStatus $from, ItemStatus $to): self
    {
        return new self(sprintf('Item %s cannot go from %s to %s.', $externalRef, $from->value, $to->value));
    }
}
