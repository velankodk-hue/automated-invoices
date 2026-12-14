<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Geo\Data\PostcodeRow;
use App\Services\Geo\Exceptions\GeoDataException;
use App\Services\Geo\Postcodes\DanishPostcodeCsv;
use App\Services\Geo\Postcodes\DanishPostcodeSource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Downloads the Danish postcode list once and writes the committed CSV the seeder loads.
 * A developer command: production only runs the seeder.
 */
#[Description('Download the Danish postcodes and write database/data/danish-postcodes.csv')]
#[Signature('geo:fetch-danish-postcodes {--path= : Write here instead of database/data/danish-postcodes.csv}')]
final class GeoFetchDanishPostcodesCommand extends Command
{
    /** Shown after writing, to check the file by eye. */
    private const array SPOT_CHECKS = ['2770', '2650', '1123', '1172', '1704', '2450'];

    public function handle(DanishPostcodeSource $source): int
    {
        $option = $this->option('path');
        $path = is_string($option) && $option !== '' ? $option : DanishPostcodeCsv::path();

        try {
            $rows = DanishPostcodeCsv::write($path, $source->fetch(), [
                'Danish postcodes and towns, loaded into danish_postcodes by DanishPostcodeSeeder.',
                $source->attribution(),
                'Regenerate with: php artisan geo:fetch-danish-postcodes (fetched '.now()->toDateString().').',
            ]);
        } catch (GeoDataException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Wrote %d rows to %s.', count($rows), $path));

        foreach (self::SPOT_CHECKS as $postcode) {
            $towns = array_map(
                static fn (PostcodeRow $row): string => $row->town,
                array_values(array_filter($rows, static fn (PostcodeRow $row): bool => $row->postcode === $postcode)),
            );
            $this->components->twoColumnDetail($postcode, $towns === [] ? '<fg=red>missing</>' : implode(', ', $towns));
        }

        return self::SUCCESS;
    }
}
