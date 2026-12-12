<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\ProductData;
use App\Services\Economic\EconomicClient;

/**
 * Reference data; the app reads it through EconomicReferenceData (cached).
 */
final readonly class ProductsApi
{
    public function __construct(private EconomicClient $client) {}

    /**
     * @return list<ProductData>
     */
    public function all(): array
    {
        return array_map(ProductData::fromFields(...), $this->client->all('/products'));
    }
}
