<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Ingestion\Contracts\ListsSourceStatuses;
use App\Ingestion\Contracts\RedactsPersonalData;
use App\Ingestion\Contracts\Transformer;
use App\Ingestion\Exceptions\SourceConfigurationException;
use App\Models\Source;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves the per-source parts named in the sources table. Only classes that implement
 * Transformer are accepted, so the column can never make the app build something else.
 */
final readonly class SourceRegistry
{
    public function __construct(private Container $container) {}

    /**
     * @throws SourceConfigurationException
     */
    public function transformerFor(Source $source): Transformer
    {
        $class = $source->transformer;

        if (! class_exists($class) || ! is_subclass_of($class, Transformer::class)) {
            throw SourceConfigurationException::transformer($source);
        }

        return $this->container->make($class);
    }

    /**
     * The statuses the source can report, for the importable-statuses setting; empty when
     * its transformer doesn't list them (or isn't usable).
     *
     * @return list<string>
     */
    public function statusesFor(Source $source): array
    {
        try {
            $transformer = $this->transformerFor($source);
        } catch (SourceConfigurationException) {
            return [];
        }

        return $transformer instanceof ListsSourceStatuses ? $transformer->statuses() : [];
    }

    /**
     * Where the source's payloads hold personal data, for retention:redact; empty when its
     * transformer doesn't say (or isn't usable), so nothing is redacted by guesswork.
     *
     * @return list<string>
     */
    public function personalDataPathsFor(Source $source): array
    {
        try {
            $transformer = $this->transformerFor($source);
        } catch (SourceConfigurationException) {
            return [];
        }

        return $transformer instanceof RedactsPersonalData ? $transformer->personalDataPaths() : [];
    }
}
