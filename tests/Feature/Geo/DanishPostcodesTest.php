<?php

declare(strict_types=1);

use App\Models\DanishPostcode;
use App\Services\Geo\Postcodes\GeoNamesPostcodeSource;
use Database\Seeders\DanishPostcodeSeeder;
use Illuminate\Support\Facades\Http;

/**
 * A GeoNames-style zip: DK.txt, tab-separated, with the given lines.
 *
 * @param  list<string>  $lines
 */
function geoNamesZip(array $lines): string
{
    $path = sys_get_temp_dir().'/geonames-test-'.bin2hex(random_bytes(6)).'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('DK.txt', implode("\n", $lines)."\n");
    $zip->close();
    $contents = (string) file_get_contents($path);
    unlink($path);

    return $contents;
}

function tempCsvPath(): string
{
    return sys_get_temp_dir().'/danish-postcodes-test-'.bin2hex(random_bytes(6)).'.csv';
}

it('writes the GeoNames postcodes sorted, deduplicated and credited', function (): void {
    Http::preventStrayRequests();
    Http::fake([GeoNamesPostcodeSource::URL => Http::response(geoNamesZip([
        "DK\t2770\tKastrup\tCapital Region\t17",
        "DK\t1123\tKøbenhavn K\tCapital Region\t17",
        "DK\t3140\tÅlsgårde\tCapital Region\t17",
        "DK\t1123\tKøbenhavn K\tCapital Region\t17",
    ]))]);
    $path = tempCsvPath();

    $this->artisan('geo:fetch-danish-postcodes', ['--path' => $path])
        ->expectsOutputToContain('Wrote 3 rows')
        ->assertSuccessful();

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    unlink($path);
    expect(array_values(array_filter($lines, fn (string $line): bool => ! str_starts_with($line, '#'))))
        ->toBe(['postcode,town', '1123,"København K"', '2770,Kastrup', '3140,Ålsgårde'])
        ->and(implode("\n", $lines))->toContain('GeoNames (geonames.org)')
        ->and(implode("\n", $lines))->toContain('CC BY 4.0');
});

it('fails without writing when GeoNames answers with an error', function (): void {
    Http::preventStrayRequests();
    Http::fake([GeoNamesPostcodeSource::URL => Http::response('Unavailable', 503)]);
    $path = tempCsvPath();

    $this->artisan('geo:fetch-danish-postcodes', ['--path' => $path])
        ->expectsOutputToContain('GeoNames answered HTTP 503')
        ->assertFailed();

    expect(file_exists($path))->toBeFalse();
});

it('loads the CSV so the table equals the file, also when run again', function (): void {
    $path = tempCsvPath();
    file_put_contents($path, "# test\npostcode,town\n1123,\"København K\"\n2770,Kastrup\n");
    (new DanishPostcodeSeeder)->run($path);
    file_put_contents($path, "# test\npostcode,town\n1123,\"København K\"\n2650,Hvidovre\n");

    (new DanishPostcodeSeeder)->run($path);
    unlink($path);

    expect(DanishPostcode::query()->orderBy('postcode')->get(['postcode', 'town', 'town_normalized'])->toArray())->toBe([
        ['postcode' => '1123', 'town' => 'København K', 'town_normalized' => 'kobenhavn k'],
        ['postcode' => '2650', 'town' => 'Hvidovre', 'town_normalized' => 'hvidovre'],
    ])->and(DanishPostcode::query()->whereNull('imported_at')->count())->toBe(0);
});

it('ships a postcode file with the spot-checked towns', function (string $postcode, string $town): void {
    (new DanishPostcodeSeeder)->run();

    expect(DanishPostcode::query()->where('postcode', $postcode)->pluck('town')->all())->toContain($town);
})->with([
    ['2770', 'Kastrup'],
    ['2650', 'Hvidovre'],
    ['1123', 'København K'],
    ['1172', 'København K'],
    ['1704', 'København V'],
    ['2450', 'København SV'],
]);
