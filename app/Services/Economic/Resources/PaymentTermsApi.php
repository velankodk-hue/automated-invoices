<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\PaymentTermsData;
use App\Services\Economic\EconomicClient;

/**
 * Reference data; the app reads it through EconomicReferenceData (cached).
 */
final readonly class PaymentTermsApi
{
    public function __construct(private EconomicClient $client) {}

    /**
     * @return list<PaymentTermsData>
     */
    public function all(): array
    {
        return array_map(PaymentTermsData::fromFields(...), $this->client->all('/payment-terms'));
    }
}
