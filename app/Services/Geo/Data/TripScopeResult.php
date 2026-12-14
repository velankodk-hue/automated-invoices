<?php

declare(strict_types=1);

namespace App\Services\Geo\Data;

use App\Enums\TripScope;
use App\Enums\TripScopeMethod;

/**
 * An item's trip scope and, per location id, the country found for its address.
 */
final readonly class TripScopeResult
{
    /**
     * @param  array<int, Resolution>  $locations  location id => resolution (placeholders unresolved)
     */
    public function __construct(
        public TripScope $scope,
        public ?TripScopeMethod $method,
        public array $locations,
    ) {}
}
