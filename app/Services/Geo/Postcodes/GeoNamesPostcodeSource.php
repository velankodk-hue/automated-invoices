<?php

declare(strict_types=1);

namespace App\Services\Geo\Postcodes;

use App\Services\Geo\Data\PostcodeRow;
use App\Services\Geo\Exceptions\GeoDataException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use ZipArchive;

/**
 * GeoNames' Danish postal codes (download.geonames.org/export/zip/DK.zip, CC BY 4.0, no key).
 * The zip holds DK.txt, tab-separated: country, postcode, town, then admin areas and coordinates.
 */
final class GeoNamesPostcodeSource implements DanishPostcodeSource
{
    public const string URL = 'https://download.geonames.org/export/zip/DK.zip';

    public function fetch(): array
    {
        try {
            $response = Http::timeout(30)->connectTimeout(10)->retry(3, 1000, throw: false)->get(self::URL);
        } catch (ConnectionException $exception) {
            throw new GeoDataException('GeoNames could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        if (! $response->successful()) {
            throw new GeoDataException(sprintf('GeoNames answered HTTP %d.', $response->status()));
        }

        return $this->parse($this->unzip($response->body()));
    }

    public function attribution(): string
    {
        return 'Source: GeoNames (geonames.org), '.self::URL.', licensed under CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/).';
    }

    private function unzip(string $zip): string
    {
        // ZipArchive reads only from a file; a random name, removed afterwards.
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'geonames-dk-'.bin2hex(random_bytes(8)).'.zip';

        try {
            file_put_contents($path, $zip);
            $archive = new ZipArchive;

            if ($archive->open($path, ZipArchive::RDONLY) !== true) {
                throw new GeoDataException('The GeoNames download is not a zip file.');
            }

            $text = $archive->getFromName('DK.txt');
            $archive->close();

            if ($text === false) {
                throw new GeoDataException('The GeoNames zip has no DK.txt.');
            }

            return $text;
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return list<PostcodeRow>
     */
    private function parse(string $text): array
    {
        $rows = [];

        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $line) {
            $fields = explode("\t", $line);

            if (count($fields) < 3 || $fields[0] !== 'DK' || preg_match('/^[0-9]{4}$/', $fields[1]) !== 1 || trim($fields[2]) === '') {
                continue;
            }

            $rows[] = new PostcodeRow($fields[1], trim($fields[2]));
        }

        if ($rows === []) {
            throw new GeoDataException('The GeoNames file holds no Danish postcodes.');
        }

        return $rows;
    }
}
