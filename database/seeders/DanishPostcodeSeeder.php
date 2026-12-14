<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DanishPostcode;
use App\Services\Geo\Postcodes\DanishPostcodeCsv;
use App\Support\TextNormalizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads database/data/danish-postcodes.csv into danish_postcodes so the table equals the file:
 * rows are upserted, rows no longer in the file are removed, and imported_at records the load.
 * Safe in production and to run again.
 */
final class DanishPostcodeSeeder extends Seeder
{
    public function run(?string $path = null): void
    {
        $rows = DanishPostcodeCsv::read($path ?? DanishPostcodeCsv::path());
        $now = now()->format('Y-m-d H:i:s.u');
        $values = [];

        foreach ($rows as $row) {
            $normalized = TextNormalizer::normalize($row->town);
            $values[$row->postcode.'|'.$normalized] = [
                'postcode' => $row->postcode,
                'town' => $row->town,
                'town_normalized' => $normalized,
                'imported_at' => $now,
            ];
        }

        DB::transaction(function () use ($values, $now): void {
            foreach (array_chunk(array_values($values), 500) as $chunk) {
                DanishPostcode::query()->toBase()->upsert($chunk, ['postcode', 'town_normalized'], ['town', 'imported_at']);
            }

            DanishPostcode::query()->where('imported_at', '<', $now)->orWhereNull('imported_at')->delete();
        });
    }
}
