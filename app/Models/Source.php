<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductStrategy;
use App\Enums\SourceChannel;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An external system that supplies billable items, e.g. CDS (docs/database-schema.md §3.2).
 *
 * @property int $id
 * @property string $key
 * @property string|null $reference_prefix on invoices: "{prefix}-{external_ref}"; null for CDS
 * @property string $name
 * @property SourceChannel $channel
 * @property string $transformer
 * @property string $default_currency
 * @property list<string> $importable_statuses
 * @property int $import_window_days
 * @property CarbonImmutable|null $cut_over_date
 * @property ProductStrategy $product_strategy
 * @property array<array-key, mixed>|null $product_config
 * @property array<array-key, mixed>|null $config
 * @property CarbonImmutable|null $duplicate_check_until
 * @property bool $is_active
 * @property CarbonImmutable|null $last_import_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'reference_prefix', 'name', 'channel', 'transformer', 'default_currency', 'importable_statuses', 'import_window_days', 'cut_over_date', 'product_strategy', 'product_config', 'config', 'duplicate_check_until', 'is_active', 'last_import_at'])]
#[Hidden(['config'])]
final class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'product_config' => null,
        'config' => null,
        'cut_over_date' => null,
        'duplicate_check_until' => null,
        'is_active' => true,
        'last_import_at' => null,
    ];

    /**
     * @return HasMany<ImportBatch, $this>
     */
    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    /**
     * @return HasMany<SourceClient, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(SourceClient::class);
    }

    /**
     * @return HasMany<BillableItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillableItem::class);
    }

    /**
     * @return HasMany<CityCountry, $this>
     */
    public function cityCountries(): HasMany
    {
        return $this->hasMany(CityCountry::class);
    }

    /**
     * Whether the hire's service date (in the source's time zone) is inside the duplicate-check
     * window: on or before duplicate_check_until. No date: no check.
     */
    /**
     * The reference a hire's invoice carries in e-conomic (references.other), also what the
     * duplicate check and findByReference search for. Hire refs are unique per source only.
     */
    public function invoiceReference(string $externalRef): string
    {
        return $this->reference_prefix === null || $this->reference_prefix === '' ? $externalRef : $this->reference_prefix.'-'.$externalRef;
    }

    public function coversDuplicateCheck(BillableItem $item): bool
    {
        if (! $this->duplicate_check_until instanceof CarbonImmutable) {
            return false;
        }

        $zone = $item->source_time_zone;
        $serviceDate = $item->service_started_at->setTimezone(is_string($zone) && in_array($zone, timezone_identifiers_list(), true) ? $zone : 'UTC');

        return $serviceDate->toDateString() <= $this->duplicate_check_until->toDateString();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => SourceChannel::class,
            'importable_statuses' => 'array',
            'import_window_days' => 'integer',
            'cut_over_date' => 'date',
            'product_strategy' => ProductStrategy::class,
            'product_config' => 'array',
            'config' => 'encrypted:array',
            'duplicate_check_until' => 'date',
            'is_active' => 'boolean',
            'last_import_at' => 'datetime',
        ];
    }
}
