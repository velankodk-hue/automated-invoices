<?php

declare(strict_types=1);

namespace App\Services\Geo\Data;

/**
 * One Danish postcode with one of its towns, as a postcode source gives it.
 */
final readonly class PostcodeRow
{
    public function __construct(
        public string $postcode,
        public string $town,
    ) {}
}
