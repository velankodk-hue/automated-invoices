<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\TripScope;
use App\Enums\TripScopeMethod;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\StaleStatusTransition;
use App\Models\Concerns\HasUlidRouteKeys;
use App\Models\Concerns\StoresMicroseconds;
use App\Services\Invoicing\Data\PostalAddress;
use App\Support\Money;
use Brick\Money\Money as BrickMoney;
use Carbon\CarbonImmutable;
use Database\Factories\BillableItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;

/**
 * One thing to invoice: for CDS a completed hire (UI: "Hires"). Status changes only through transitionTo().
 *
 * @property int $id
 * @property string $ulid
 * @property int $source_id
 * @property string $external_ref
 * @property string|null $booking_ref
 * @property int $import_batch_id
 * @property int $source_client_id
 * @property ItemStatus $status
 * @property string $status_in_source
 * @property string|null $service_type
 * @property CarbonImmutable $service_started_at
 * @property bool $service_time_tbc
 * @property CarbonImmutable|null $service_ended_at
 * @property CarbonImmutable|null $completed_at
 * @property string|null $source_time_zone
 * @property string|null $source_city
 * @property string|null $pickup_address
 * @property string|null $dropoff_address
 * @property string|null $description
 * @property TripScope $trip_scope
 * @property TripScopeMethod|null $trip_scope_method
 * @property CarbonImmutable|null $trip_scope_resolved_at null until countries were resolved for the current locations
 * @property string|null $vehicle_type
 * @property string|null $chauffeur_name
 * @property string|null $partner_name
 * @property string|null $client_reference
 * @property string|null $recipient_name
 * @property string|null $recipient_street
 * @property string|null $recipient_zip
 * @property string|null $recipient_city
 * @property string|null $recipient_country_code
 * @property string $currency
 * @property int|null $amount_minor
 * @property int|null $revenue_ex_tax_minor
 * @property int|null $cost_minor
 * @property array<array-key, mixed> $payload
 * @property string $data_hash hash of the transformed data that decides duplicate/updated (CanonicalItemHash)
 * @property int $open_blocker_count
 * @property CarbonImmutable|null $changed_after_draft_at
 * @property CarbonImmutable|null $redacted_at
 * @property CarbonImmutable|null $retry_required_at
 * @property CarbonImmutable|null $duplicate_checked_at
 * @property CarbonImmutable|null $pending_update_at
 * @property string|null $latest_data_hash data hash of what the source sent last (the item's own hash stays frozen under a draft)
 * @property int|null $latest_amount_minor the amount the source sent last
 * @property CarbonImmutable|null $excluded_at
 * @property int|null $excluded_by
 * @property string|null $excluded_reason
 * @property ExclusionKind|null $exclusion_kind who excluded the hire: a person, or the client flag
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Source $source
 * @property-read ImportBatch $importBatch
 * @property-read SourceClient $sourceClient
 */
#[Fillable(['source_id', 'external_ref', 'booking_ref', 'import_batch_id', 'source_client_id', 'status_in_source', 'service_type', 'service_started_at', 'service_time_tbc', 'service_ended_at', 'completed_at', 'source_time_zone', 'source_city', 'pickup_address', 'dropoff_address', 'description', 'trip_scope', 'trip_scope_method', 'trip_scope_resolved_at', 'vehicle_type', 'chauffeur_name', 'partner_name', 'client_reference', 'recipient_name', 'recipient_street', 'recipient_zip', 'recipient_city', 'recipient_country_code', 'currency', 'amount_minor', 'revenue_ex_tax_minor', 'cost_minor', 'payload', 'data_hash', 'open_blocker_count', 'changed_after_draft_at', 'pending_update_at', 'latest_data_hash', 'latest_amount_minor', 'excluded_at', 'excluded_by', 'excluded_reason', 'exclusion_kind', 'retry_required_at', 'duplicate_checked_at'])]
#[RouteKey('ulid')]
final class BillableItem extends Model
{
    /** @use HasFactory<BillableItemFactory> */
    use HasFactory;

    use HasUlidRouteKeys;
    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'status' => ItemStatus::Received->value,
        'open_blocker_count' => 0,
        'booking_ref' => null,
        'service_type' => null,
        'service_ended_at' => null,
        'completed_at' => null,
        'source_time_zone' => null,
        'source_city' => null,
        'pickup_address' => null,
        'dropoff_address' => null,
        'description' => null,
        'trip_scope_method' => null,
        'trip_scope_resolved_at' => null,
        'vehicle_type' => null,
        'chauffeur_name' => null,
        'partner_name' => null,
        'client_reference' => null,
        'recipient_name' => null,
        'recipient_street' => null,
        'recipient_zip' => null,
        'recipient_city' => null,
        'recipient_country_code' => null,
        'amount_minor' => null,
        'revenue_ex_tax_minor' => null,
        'cost_minor' => null,
        'changed_after_draft_at' => null,
        'retry_required_at' => null,
        'duplicate_checked_at' => null,
        'pending_update_at' => null,
        'latest_data_hash' => null,
        'latest_amount_minor' => null,
        'service_time_tbc' => false,
        'excluded_at' => null,
        'excluded_by' => null,
        'excluded_reason' => null,
        'exclusion_kind' => null,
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
     * @return BelongsTo<ImportBatch, $this>
     */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    /**
     * @return BelongsTo<SourceClient, $this>
     */
    public function sourceClient(): BelongsTo
    {
        return $this->belongsTo(SourceClient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function excludedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'excluded_by');
    }

    /**
     * @return HasMany<ItemLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(ItemLocation::class);
    }

    /**
     * @return HasMany<ItemBlocker, $this>
     */
    public function blockers(): HasMany
    {
        return $this->hasMany(ItemBlocker::class);
    }

    /**
     * @return HasMany<ItemBlocker, $this>
     */
    public function openBlockers(): HasMany
    {
        return $this->hasMany(ItemBlocker::class)->whereNull('resolved_at');
    }

    /**
     * @return HasMany<RawRecord, $this>
     */
    public function rawRecords(): HasMany
    {
        return $this->hasMany(RawRecord::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** The amount to invoice, or null when the source sent none (an amount_invalid blocker). */
    public function recipientAddress(): PostalAddress
    {
        return new PostalAddress($this->recipient_street, $this->recipient_zip, $this->recipient_city, $this->recipient_country_code);
    }

    public function amount(): ?BrickMoney
    {
        return $this->amount_minor === null ? null : Money::fromMinor($this->amount_minor, $this->currency);
    }

    /**
     * Moves the item to $to in one conditional UPDATE, so two workers can't both take it: the
     * row changes only if it still has the status this model was loaded with. $attributes are
     * written in the same UPDATE, e.g. excluded_at / excluded_by / excluded_reason, so the row
     * is never half-changed. status is not fillable: this is the only way to change it.
     *
     * @param  array<string, mixed>  $attributes  other columns to set (not status); values as for fill()
     *
     * @throws InvalidStatusTransition when the lifecycle forbids the change
     * @throws StaleStatusTransition when the row's status changed in the meantime
     */
    public function transitionTo(ItemStatus $to, array $attributes = []): void
    {
        if (array_key_exists('status', $attributes)) {
            throw new InvalidArgumentException('Pass the new status as $to, not in $attributes.');
        }

        /** @var ItemStatus $from */
        $from = $this->getOriginal('status');

        if (! $from->canTransitionTo($to)) {
            throw InvalidStatusTransition::between($this->external_ref, $from, $to);
        }

        $now = CarbonImmutable::now();

        // A hire that failed must be retried by a person: the mark outlives blocked, excluded
        // and received, and goes only when the hire is queued again.
        if ($to === ItemStatus::Failed && $this->retry_required_at === null) {
            $attributes['retry_required_at'] = $now;
        } elseif ($to === ItemStatus::Queued) {
            $attributes['retry_required_at'] = null;
        }

        // A throwaway copy turns the values into their stored form (casts, dates, enums)
        // without touching this model before the UPDATE succeeded.
        $stored = (clone $this)->forceFill([...$attributes, 'status' => $to, 'updated_at' => $now]);
        $columns = [...array_keys($attributes), 'status', 'updated_at'];

        $affected = $this->newQuery()
            ->whereKey($this->getKey())
            ->where('status', $from->value)
            ->toBase()
            ->update(array_intersect_key($stored->getAttributes(), array_flip($columns)));

        if ($affected !== 1) {
            throw StaleStatusTransition::expected($this->external_ref, $from, $to);
        }

        $this->forceFill([...$attributes, 'status' => $to, 'updated_at' => $now]);
        $this->syncOriginalAttributes($columns);
    }

    /**
     * @return array<string, string>
     */
    /**
     * Personal data written again (a re-sent hire refreshes payload and chauffeur) is no
     * longer redacted: clearing the mark lets the next redaction run redact it again.
     */
    protected static function booted(): void
    {
        self::saving(static function (self $item): void {
            if ($item->exists && $item->isDirty(['payload', 'chauffeur_name']) && ! $item->isDirty('redacted_at')) {
                $item->setAttribute('redacted_at', null);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'import_batch_id' => 'integer',
            'source_client_id' => 'integer',
            'status' => ItemStatus::class,
            'service_started_at' => 'datetime',
            'service_time_tbc' => 'boolean',
            'service_ended_at' => 'datetime',
            'completed_at' => 'datetime',
            'trip_scope' => TripScope::class,
            'trip_scope_method' => TripScopeMethod::class,
            'trip_scope_resolved_at' => 'datetime',
            'amount_minor' => 'integer',
            'revenue_ex_tax_minor' => 'integer',
            'cost_minor' => 'integer',
            'payload' => 'array',
            'open_blocker_count' => 'integer',
            'changed_after_draft_at' => 'datetime',
            'redacted_at' => 'datetime',
            'retry_required_at' => 'datetime',
            'duplicate_checked_at' => 'datetime',
            'pending_update_at' => 'datetime',
            'latest_amount_minor' => 'integer',
            'excluded_at' => 'datetime',
            'exclusion_kind' => ExclusionKind::class,
            'excluded_by' => 'integer',
        ];
    }
}
