<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LocationRole;
use App\Enums\ResolutionMethod;
use App\Models\Concerns\StoresMicroseconds;
use Database\Factories\ItemLocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pickup (sequence 0), each stop, and drop-off (last) of an item; country detection covers them all.
 *
 * @property int $id
 * @property int $billable_item_id
 * @property int $sequence
 * @property LocationRole $role
 * @property string $address
 * @property string $address_hash
 * @property bool $is_placeholder
 * @property string|null $country_code
 * @property ResolutionMethod|null $country_method
 * @property int|null $country_confidence
 * @property bool $country_pinned a country chosen for this hire only; resolving never overwrites it
 * @property-read BillableItem $billableItem
 */
#[Fillable(['billable_item_id', 'sequence', 'role', 'address', 'address_hash', 'is_placeholder', 'country_code', 'country_method', 'country_confidence', 'country_pinned'])]
#[WithoutTimestamps]
final class ItemLocation extends Model
{
    /** @use HasFactory<ItemLocationFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'country_code' => null,
        'country_method' => null,
        'country_confidence' => null,
        'country_pinned' => false,
    ];

    /**
     * @return BelongsTo<BillableItem, $this>
     */
    public function billableItem(): BelongsTo
    {
        return $this->belongsTo(BillableItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billable_item_id' => 'integer',
            'sequence' => 'integer',
            'role' => LocationRole::class,
            'is_placeholder' => 'boolean',
            'country_method' => ResolutionMethod::class,
            'country_confidence' => 'integer',
            'country_pinned' => 'boolean',
        ];
    }
}
