<?php

declare(strict_types=1);

namespace App\Services\Geo\Postcodes;

use App\Services\Geo\Data\PostcodeRow;
use App\Services\Geo\Exceptions\GeoDataException;

/**
 * database/data/danish-postcodes.csv: "#" comment lines (origin and licence), a
 * "postcode,town" header, then one row per postcode and town, sorted and deduplicated.
 */
final class DanishPostcodeCsv
{
    public static function path(): string
    {
        return database_path('data/danish-postcodes.csv');
    }

    /**
     * @param  list<PostcodeRow>  $rows
     * @param  list<string>  $comments
     * @return list<PostcodeRow> the rows written
     */
    public static function write(string $path, array $rows, array $comments): array
    {
        $unique = [];

        foreach ($rows as $row) {
            $unique[$row->postcode."\t".$row->town] = $row;
        }

        ksort($unique, SORT_STRING);
        $rows = array_values($unique);

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            throw new GeoDataException(sprintf('Cannot write %s.', $path));
        }

        foreach ($comments as $comment) {
            fwrite($handle, '# '.$comment."\n");
        }

        fputcsv($handle, ['postcode', 'town'], escape: '\\', eol: "\n");

        foreach ($rows as $row) {
            fputcsv($handle, [$row->postcode, $row->town], escape: '\\', eol: "\n");
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return list<PostcodeRow>
     */
    public static function read(string $path): array
    {
        $handle = is_readable($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            throw new GeoDataException(sprintf('Cannot read %s.', $path));
        }

        $rows = [];

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");

            if ($line === '' || str_starts_with($line, '#') || $line === 'postcode,town') {
                continue;
            }

            $fields = str_getcsv($line, escape: '\\');

            if (count($fields) !== 2 || preg_match('/^[0-9]{4}$/', (string) $fields[0]) !== 1 || trim((string) $fields[1]) === '') {
                fclose($handle);

                throw new GeoDataException(sprintf('Unexpected line in %s: %s', $path, $line));
            }

            $rows[] = new PostcodeRow((string) $fields[0], trim((string) $fields[1]));
        }

        fclose($handle);

        return $rows;
    }
}
