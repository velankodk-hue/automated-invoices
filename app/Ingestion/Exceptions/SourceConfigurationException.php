<?php

declare(strict_types=1);

namespace App\Ingestion\Exceptions;

use App\Models\Source;
use RuntimeException;

/**
 * A source row points at something the app can't use (e.g. a transformer class that
 * doesn't exist or doesn't implement Transformer).
 */
final class SourceConfigurationException extends RuntimeException
{
    public static function transformer(Source $source): self
    {
        return new self(sprintf('Source "%s" has no usable transformer ("%s").', $source->key, $source->transformer));
    }
}
