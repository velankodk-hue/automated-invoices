<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\RawRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record exactly as a source sent it, stored before it is transformed.
 *
 * @property int $id
 * @property int $import_batch_id
 * @property int $source_id
 * @property int|null $row_number
 * @property int|null $batch_index
 * @property string|null $external_ref
 * @property array<array-key, mixed> $payload
 * @property string $payload_hash
 * @property RawRecordStatus $status
 * @property RawRecordReason|null $reason_code
 * @property array<array-key, mixed>|null $errors
 * @property string|null $transformer_version
 * @property int|null $billable_item_id
 * @property CarbonImmutable $received_at
 * @property-read Source $source
 * @property-read ImportBatch $importBatch
 * @property-read BillableItem|null $billableItem
 */
#[Fillable(['import_batch_id', 'source_id', 'row_number', 'batch_index', 'external_ref', 'payload', 'payload_hash', 'status', 'reason_code', 'errors', 'transformer_version', 'billable_item_id', 'received_at'])]
#[WithoutTimestamps]
final class RawRecord extends Model
{
    /** @use HasFactory<RawRecordFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'row_number' => null,
        'batch_index' => null,
        'reason_code' => null,
        'external_ref' => null,
        'errors' => null,
        'transformer_version' => null,
        'billable_item_id' => null,
    ];

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'import_batch_id' => 'integer',
            'source_id' => 'integer',
            'row_number' => 'integer',
            'payload' => 'array',
            'batch_index' => 'integer',
            'status' => RawRecordStatus::class,
            'reason_code' => RawRecordReason::class,
            'errors' => 'array',
            'billable_item_id' => 'integer',
            'received_at' => 'datetime',
        ];
    }
}
