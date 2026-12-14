<?php

declare(strict_types=1);

namespace App\Services\Geo\Data;

use App\Enums\TripScope;
use App\Enums\TripScopeMethod;

/**
 * One item after resolving: its scope, how it was found, and per location in route order its
 * country code, UNRESOLVED or PLACEHOLDER.
 */
final readonly class ResolvedItem
{
    public const string UNRESOLVED = '?';

    public const string PLACEHOLDER = '–';

    /**
     * @param  list<string>  $route
     */
    public function __construct(
        public int $itemId,
        public string $externalRef,
        public TripScope $scope,
        public ?TripScopeMethod $method,
        public array $route,
        public bool $changed,
    ) {}
}
