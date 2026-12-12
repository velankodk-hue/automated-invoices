<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\EconomicClient;

/**
 * Reference data; the app reads it through EconomicReferenceData (cached).
 */
final readonly class VatZonesApi
{
    public function __construct(private EconomicClient $client) {}

    /**
     * @return list<VatZoneData>
     */
    public function all(): array
    {
        return array_map(VatZoneData::fromFields(...), $this->client->all('/vat-zones'));
    }
}
