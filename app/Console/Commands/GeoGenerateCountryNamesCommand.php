<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Geo\CountryNamesGenerator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Regenerates app/Services/Geo/CountryNames.php from ext-intl. A developer command: the
 * generated file is committed.
 */
#[Description('Regenerate the country-name list the country resolver uses (from ext-intl)')]
#[Signature('geo:generate-country-names')]
final class GeoGenerateCountryNamesCommand extends Command
{
    public function handle(CountryNamesGenerator $generator): int
    {
        $path = app_path('Services/Geo/CountryNames.php');
        file_put_contents($path, $generator->source());

        $this->components->info(sprintf('Wrote %s: %d names for %d countries.', $path, count($generator->names()), count($generator->codes())));

        foreach ($generator->collisions() as $collision) {
            $this->components->warn('Collision, earlier language kept: '.$collision);
        }

        return self::SUCCESS;
    }
}
