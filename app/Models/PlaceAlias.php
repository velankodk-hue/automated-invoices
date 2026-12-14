<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\PlaceAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A normalised place name (city, airport, local spelling) that tells the country.
 *
 * @property int $id
 * @property string $alias_normalized
 * @property string $country_code
 * @property string|null $note
 * @property bool $is_active inactive aliases are ignored by the resolver; "delete" in the UI deactivates
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['alias_normalized', 'country_code', 'note', 'is_active'])]
final class PlaceAlias extends Model
{
    /** @use HasFactory<PlaceAliasFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'note' => null,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
