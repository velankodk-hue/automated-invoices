<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportBatchStatus;
use App\Enums\SourceChannel;
use App\Models\Concerns\HasUlidRouteKeys;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\ImportBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One import run from a source: an MCP run sent in parts, later a file or an API pull.
 *
 * @property int $id
 * @property string $ulid
 * @property int $source_id
 * @property SourceChannel $channel
 * @property string|null $client_run_id
 * @property ImportBatchStatus $status
 * @property CarbonImmutable|null $window_start
 * @property CarbonImmutable|null $window_end
 * @property int $batch_count
 * @property int $batches_received
 * @property int|null $declared_row_count
 * @property int|null $declared_total_minor
 * @property bool|null $checksum_match
 * @property int $received_count
 * @property int $accepted_count
 * @property int $duplicate_count
 * @property int $updated_count
 * @property int $changed_after_draft_count
 * @property int $deferred_count
 * @property int $rejected_count
 * @property string|null $file_path
 * @property string|null $original_filename
 * @property string|null $file_checksum
 * @property bool $is_dry_run
 * @property int $created_by
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property-read Source $source
 * @property-read User $creator
 */
#[Fillable(['source_id', 'channel', 'client_run_id', 'status', 'window_start', 'window_end', 'batch_count', 'batches_received', 'declared_row_count', 'declared_total_minor', 'checksum_match', 'received_count', 'accepted_count', 'duplicate_count', 'updated_count', 'changed_after_draft_count', 'deferred_count', 'rejected_count', 'file_path', 'original_filename', 'file_checksum', 'is_dry_run', 'created_by', 'started_at', 'finished_at'])]
#[RouteKey('ulid')]
#[WithoutTimestamps]
final class ImportBatch extends Model
{
    /** @use HasFactory<ImportBatchFactory> */
    use HasFactory;

    use HasUlidRouteKeys;
    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'client_run_id' => null,
        'window_start' => null,
        'window_end' => null,
        'batch_count' => 1,
        'batches_received' => 0,
        'declared_row_count' => null,
        'declared_total_minor' => null,
        'checksum_match' => null,
        'received_count' => 0,
        'accepted_count' => 0,
        'duplicate_count' => 0,
        'updated_count' => 0,
        'changed_after_draft_count' => 0,
        'deferred_count' => 0,
        'rejected_count' => 0,
        'file_path' => null,
        'original_filename' => null,
        'file_checksum' => null,
        'is_dry_run' => false,
        'finished_at' => null,
    ];

    /**
     * The ulid column is generated; id stays the auto-increment key.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<RawRecord, $this>
     */
    public function rawRecords(): HasMany
    {
        return $this->hasMany(RawRecord::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'channel' => SourceChannel::class,
            'status' => ImportBatchStatus::class,
            'window_start' => 'date',
            'window_end' => 'date',
            'batch_count' => 'integer',
            'batches_received' => 'integer',
            'declared_row_count' => 'integer',
            'declared_total_minor' => 'integer',
            'checksum_match' => 'boolean',
            'received_count' => 'integer',
            'accepted_count' => 'integer',
            'duplicate_count' => 'integer',
            'updated_count' => 'integer',
            'changed_after_draft_count' => 'integer',
            'deferred_count' => 'integer',
            'rejected_count' => 'integer',
            'is_dry_run' => 'boolean',
            'created_by' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
