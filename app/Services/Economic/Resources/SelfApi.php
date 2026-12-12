<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\AgreementData;
use App\Services\Economic\EconomicClient;

final readonly class SelfApi
{
    public function __construct(private EconomicClient $client) {}

    public function get(): AgreementData
    {
        return AgreementData::fromFields($this->client->get('/self')->fields());
    }
}
