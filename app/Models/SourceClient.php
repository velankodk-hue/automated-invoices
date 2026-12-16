<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\StoresMicroseconds;
use App\Services\Customers\Data\CustomerCandidate;
use Carbon\CarbonImmutable;
use Database\Factories\SourceClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A client as the source knows it (UI: "Clients"), linked to an e-conomic customer through CustomerMapping.
 *
 * @property int $id
 * @property int $source_id
 * @property string $external_code
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $registration_no
 * @property bool $is_adhoc
 * @property bool $may_pay_by_link
 * @property bool $is_excluded
 * @property array<array-key, mixed>|null $raw_payload
 * @property array<array-key, mixed>|null $customer_candidates
 * @property CarbonImmutable|null $candidates_checked_at
 * @property CarbonImmutable|null $candidates_requested_at
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Source $source
 */
#[Fillable(['source_id', 'external_code', 'name', 'email', 'phone', 'address', 'registration_no', 'is_adhoc', 'may_pay_by_link', 'is_excluded', 'raw_payload', 'customer_candidates', 'candidates_checked_at', 'candidates_requested_at', 'first_seen_at', 'last_seen_at'])]
final class SourceClient extends Model
{
    /** @use HasFactory<SourceClientFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'email' => null,
        'phone' => null,
        'address' => null,
        'registration_no' => null,
        'is_adhoc' => false,
        'may_pay_by_link' => false,
        'is_excluded' => false,
        'raw_payload' => null,
        'customer_candidates' => null,
        'candidates_checked_at' => null,
        'candidates_requested_at' => null,
    ];

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /**
     * @return HasMany<BillableItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillableItem::class);
    }

    /**
     * @return HasMany<CustomerMapping, $this>
     */
    public function customerMappings(): HasMany
    {
        return $this->hasMany(CustomerMapping::class);
    }

    /**
     * @return HasOne<CustomerMapping, $this>
     */
    public function activeMapping(): HasOne
    {
        // One active link per agreement: only the current agreement's counts.
        return $this->hasOne(CustomerMapping::class)
            ->where('economic_agreement_id', EconomicAgreement::current()->id ?? 0)
            ->whereNull('invalidated_at');
    }

    /**
     * The customers the lookup suggested, exact matches first.
     *
     * @return list<CustomerCandidate>
     */
    public function candidates(): array
    {
        $stored = is_array($this->customer_candidates) ? $this->customer_candidates : [];

        return array_values(array_filter(array_map(
            static fn (mixed $row): ?CustomerCandidate => is_array($row) ? CustomerCandidate::fromArray($row) : null,
            $stored,
        )));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'is_adhoc' => 'boolean',
            'may_pay_by_link' => 'boolean',
            'is_excluded' => 'boolean',
            'raw_payload' => 'array',
            'customer_candidates' => 'array',
            'candidates_checked_at' => 'datetime',
            'candidates_requested_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }
}
