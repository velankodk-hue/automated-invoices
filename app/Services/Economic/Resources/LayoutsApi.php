<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\LayoutData;
use App\Services\Economic\EconomicClient;

/**
 * Reference data; the app reads it through EconomicReferenceData (cached).
 */
final readonly class LayoutsApi
{
    public function __construct(private EconomicClient $client) {}

    /**
     * @return list<LayoutData>
     */
    public function all(): array
    {
        return array_map(LayoutData::fromFields(...), $this->client->all('/layouts'));
    }
}
