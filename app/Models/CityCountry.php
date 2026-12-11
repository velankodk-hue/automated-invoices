<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\StoresMicroseconds;
use Database\Factories\CityCountryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A source's operating city and its country: the fallback when no address resolves.
 *
 * @property int $id
 * @property int $source_id
 * @property string $city_normalized
 * @property string $country_code
 */
#[Fillable(['source_id', 'city_normalized', 'country_code'])]
#[WithoutTimestamps]
final class CityCountry extends Model
{
    /** @use HasFactory<CityCountryFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
        ];
    }
}
