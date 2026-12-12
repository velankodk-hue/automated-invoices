<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AgreementStatus;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Database\Factories\EconomicAgreementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The e-conomic agreement invoices are created in. One row (single company).
 *
 * @property int $id
 * @property string $name
 * @property int $agreement_number
 * @property string|null $grant_token null once disconnected
 * @property AgreementStatus $status
 * @property CarbonImmutable|null $verified_at
 * @property string|null $last_error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'agreement_number', 'grant_token', 'status', 'verified_at', 'last_error'])]
#[Hidden(['grant_token'])]
final class EconomicAgreement extends Model
{
    /** @use HasFactory<EconomicAgreementFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'verified_at' => null,
        'last_error' => null,
    ];

    public function isConnected(): bool
    {
        return $this->status === AgreementStatus::Connected && $this->grant_token !== null;
    }

    /**
     * The single agreement row, if one was ever connected.
     */
    public static function current(): ?self
    {
        return self::query()->oldest('id')->first();
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<CustomerMapping, $this>
     */
    public function customerMappings(): HasMany
    {
        return $this->hasMany(CustomerMapping::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'agreement_number' => 'integer',
            'grant_token' => 'encrypted',
            'status' => AgreementStatus::class,
            'verified_at' => 'datetime',
        ];
    }
}
