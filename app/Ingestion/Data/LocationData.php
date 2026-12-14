<?php

declare(strict_types=1);

namespace App\Ingestion\Data;

use App\Enums\LocationRole;

/**
 * One place on the route; placeholders ("As directed", "TbC") are kept but ignored for
 * the trip scope.
 */
final readonly class LocationData
{
    public function __construct(
        public LocationRole $role,
        public string $address,
        public bool $isPlaceholder,
    ) {}
}
