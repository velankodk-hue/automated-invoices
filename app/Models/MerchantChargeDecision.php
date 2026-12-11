<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\MerchantChargeDecisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Staff's answer to "paying by payment link?" for one external ref; can be recorded before the import.
 *
 * @property int $id
 * @property int $source_id
 * @property string $external_ref
 * @property int|null $billable_item_id
 * @property bool $applies
 * @property int $rate_bps
 * @property CarbonImmutable|null $payment_link_sent_at
 * @property string|null $provider
 * @property string|null $provider_reference
 * @property int $decided_by
 * @property CarbonImmutable $decided_at
 * @property string|null $note
 */
#[Fillable(['source_id', 'external_ref', 'billable_item_id', 'applies', 'rate_bps', 'payment_link_sent_at', 'provider', 'provider_reference', 'decided_by', 'decided_at', 'note'])]
#[WithoutTimestamps]
final class MerchantChargeDecision extends Model
{
    /** @use HasFactory<MerchantChargeDecisionFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'billable_item_id' => null,
        'payment_link_sent_at' => null,
        'provider' => null,
        'provider_reference' => null,
        'note' => null,
    ];

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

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
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'billable_item_id' => 'integer',
            'applies' => 'boolean',
            'rate_bps' => 'integer',
            'payment_link_sent_at' => 'datetime',
            'decided_by' => 'integer',
            'decided_at' => 'datetime',
        ];
    }
}
