<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BlockerKind;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\ItemBlockerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reason an item can't be invoiced yet. Only one open blocker per (item, type, field): the database enforces it through open_key.
 *
 * @property int $id
 * @property int $billable_item_id
 * @property BlockerType $type
 * @property BlockerKind $kind
 * @property string|null $field
 * @property string $message_key
 * @property array<array-key, mixed>|null $message_params
 * @property array<array-key, mixed>|null $context
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by
 * @property BlockerResolution|null $resolution
 * @property string|null $resolution_note
 */
#[Fillable(['billable_item_id', 'type', 'kind', 'field', 'message_key', 'message_params', 'context', 'detected_at', 'resolved_at', 'resolved_by', 'resolution', 'resolution_note'])]
#[WithoutTimestamps]
final class ItemBlocker extends Model
{
    /** @use HasFactory<ItemBlockerFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'field' => null,
        'message_params' => null,
        'context' => null,
        'resolved_at' => null,
        'resolved_by' => null,
        'resolution' => null,
        'resolution_note' => null,
    ];

    /**
     * @return BelongsTo<BillableItem, $this>
     */
    public function billableItem(): BelongsTo
    {
        return $this->belongsTo(BillableItem::class);
    }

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
            'billable_item_id' => 'integer',
            'type' => BlockerType::class,
            'kind' => BlockerKind::class,
            'message_params' => 'array',
            'context' => 'array',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolved_by' => 'integer',
            'resolution' => BlockerResolution::class,
        ];
    }
}
