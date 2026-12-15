<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\BlockerType;
use RuntimeException;

/**
 * The hire's lines can't be built yet: what decides them (product, amount, merchant charge,
 * the product settings) is still open.
 */
final class InvoiceNotBuildable extends RuntimeException
{
    /**
     * @param  list<BlockerType>  $reasons
     */
    public function __construct(public readonly string $externalRef, public readonly array $reasons)
    {
        parent::__construct(sprintf('The invoice lines of %s cannot be built: %s.', $externalRef, implode(', ', array_map(static fn (BlockerType $type): string => $type->value, $reasons))));
    }
}
