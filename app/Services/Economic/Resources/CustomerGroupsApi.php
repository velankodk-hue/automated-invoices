<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\CustomerGroupData;
use App\Services\Economic\EconomicClient;

/**
 * Reference data; the app reads it through EconomicReferenceData (cached).
 */
final readonly class CustomerGroupsApi
{
    public function __construct(private EconomicClient $client) {}

    /**
     * @return list<CustomerGroupData>
     */
    public function all(): array
    {
        return array_map(CustomerGroupData::fromFields(...), $this->client->all('/customer-groups'));
    }
}
