<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MatchMethod;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerMappingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permanent link from a source client to an e-conomic customer. Only one active link per (client, agreement): active_key.
 *
 * @property int $id
 * @property int $source_client_id
 * @property int $economic_agreement_id
 * @property int $economic_customer_number
 * @property string $economic_customer_name
 * @property MatchMethod $match_method
 * @property int|null $linked_by
 * @property CarbonImmutable $linked_at
 * @property CarbonImmutable|null $invalidated_at
 * @property string|null $invalidated_reason
 */
#[Fillable(['source_client_id', 'economic_agreement_id', 'economic_customer_number', 'economic_customer_name', 'match_method', 'linked_by', 'linked_at', 'invalidated_at', 'invalidated_reason'])]
#[WithoutTimestamps]
final class CustomerMapping extends Model
{
    /** @use HasFactory<CustomerMappingFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'linked_by' => null,
        'invalidated_at' => null,
        'invalidated_reason' => null,
    ];

    /**
     * @return BelongsTo<SourceClient, $this>
     */
    public function sourceClient(): BelongsTo
    {
        return $this->belongsTo(SourceClient::class);
    }

    /**
     * @return BelongsTo<EconomicAgreement, $this>
     */
    public function economicAgreement(): BelongsTo
    {
        return $this->belongsTo(EconomicAgreement::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_client_id' => 'integer',
            'economic_agreement_id' => 'integer',
            'economic_customer_number' => 'integer',
            'match_method' => MatchMethod::class,
            'linked_by' => 'integer',
            'linked_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }
}
