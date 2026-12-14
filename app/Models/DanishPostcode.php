<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\DanishPostcodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A Danish postcode with its town. A postcode counts as Danish only together with its town.
 *
 * @property int $id
 * @property string $postcode
 * @property string $town
 * @property string $town_normalized
 * @property CarbonImmutable|null $imported_at
 */
#[Fillable(['postcode', 'town', 'town_normalized', 'imported_at'])]
#[WithoutTimestamps]
final class DanishPostcode extends Model
{
    /** @use HasFactory<DanishPostcodeFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'imported_at' => 'datetime',
        ];
    }
}
