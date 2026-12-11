<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CountrySource;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\AddressCountryCacheFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The country found for an address, so each address is resolved once and staff choices are remembered.
 *
 * @property int $id
 * @property string $address_hash
 * @property string $normalized_address
 * @property string $country_code
 * @property CountrySource $source
 * @property int $confidence
 * @property string|null $provider
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Table('address_country_cache')]
#[Fillable(['address_hash', 'normalized_address', 'country_code', 'source', 'confidence', 'provider', 'resolved_by'])]
final class AddressCountryCache extends Model
{
    /** @use HasFactory<AddressCountryCacheFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'provider' => null,
        'resolved_by' => null,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => CountrySource::class,
            'confidence' => 'integer',
            'resolved_by' => 'integer',
        ];
    }
}
