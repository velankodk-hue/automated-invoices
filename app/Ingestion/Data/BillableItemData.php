<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use Carbon\CarbonImmutable;

/**
 * The canonical item every transformer produces (docs/ingestion-architecture.md §4).
 * Times are UTC; money is in minor units of $currency.
 */
final readonly class BillableItemData
{
    /**
     * @param  list<LocationData>  $locations  pickup first, drop-off last
     */
    public function __construct(
        public string $externalRef,
        public string $statusInSource,
        public CarbonImmutable $serviceStartedAt,
        public ClientData $client,
        public string $currency,
        public ?int $amountMinor,
        public array $locations = [],
        public bool $serviceTimeTbc = false,
        public ?string $bookingRef = null,
        public ?string $serviceType = null,
        public ?CarbonImmutable $serviceEndedAt = null,
        public ?CarbonImmutable $completedAt = null,
        public ?string $sourceTimeZone = null,
        public ?string $sourceCity = null,
        public ?string $description = null,
        public ?string $vehicleType = null,
        public ?string $chauffeurName = null,
        public ?string $partnerName = null,
        public ?string $clientReference = null,
        public ?int $revenueExTaxMinor = null,
        public ?int $costMinor = null,
    ) {}

    public function pickupAddress(): ?string
    {
        return $this->locations === [] ? null : $this->locations[0]->address;
    }

    public function dropoffAddress(): ?string
    {
        return count($this->locations) < 2 ? null : $this->locations[count($this->locations) - 1]->address;
    }
}
