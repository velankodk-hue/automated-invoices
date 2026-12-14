<?php

declare(strict_types=1);

namespace App\Services\Geo\Postcodes;

use App\Services\Geo\Data\PostcodeRow;
use App\Services\Geo\Exceptions\GeoDataException;

/**
 * Where `geo:fetch-danish-postcodes` gets the postcode list. Only that command uses it; the
 * seeder reads the committed CSV, so another source (e.g. Dataforsyningen with a token) can be
 * bound instead without touching the seeder.
 */
interface DanishPostcodeSource
{
    /**
     * @return list<PostcodeRow>
     *
     * @throws GeoDataException
     */
    public function fetch(): array;

    /** Credit line written at the top of the CSV (licence and origin). */
    public function attribution(): string;
}
