<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AgreementStatus;
use App\Models\Concerns\StoresMicroseconds;
use App\Services\Economic\Support\CurrentAgreement;
use Carbon\CarbonImmutable;
use Database\Factories\EconomicAgreementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The e-conomic agreement invoices are created in. One row (single company): its grant
 * token is shared by every user and by background jobs.
 *
 * @property int $id
 * @property string $name
 * @property int $agreement_number
 * @property string|null $grant_token null once disconnected
 * @property string|null $granted_by_name the e-conomic user the token was granted under
 * @property string|null $granted_by_email
 * @property AgreementStatus $status
 * @property CarbonImmutable|null $verified_at
 * @property string|null $last_error
 * @property list<string>|null $currencies the agreement's enabled currency codes; null until first refreshed
 * @property CarbonImmutable|null $currencies_refreshed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'agreement_number', 'grant_token', 'granted_by_name', 'granted_by_email', 'status', 'verified_at', 'last_error', 'currencies', 'currencies_refreshed_at'])]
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
        'granted_by_name' => null,
        'granted_by_email' => null,
        'verified_at' => null,
        'last_error' => null,
        'currencies' => null,
        'currencies_refreshed_at' => null,
    ];

    public function isConnected(): bool
    {
        return $this->status === AgreementStatus::Connected && $this->grant_token !== null;
    }

    /**
     * "Name (email)" of the e-conomic user the token was granted under, if e-conomic said.
     */
    public function grantedBy(): ?string
    {
        return match (true) {
            $this->granted_by_name !== null && $this->granted_by_email !== null => sprintf('%s (%s)', $this->granted_by_name, $this->granted_by_email),
            default => $this->granted_by_name ?? $this->granted_by_email,
        };
    }

    /**
     * The agreement in use: the one connected last, if any was ever connected. Read once per
     * request or job.
     */
    public static function current(): ?self
    {
        // One row per agreement ever connected; the current one is the last connected (a
        // disconnect keeps it current, so the connection rule still reports it).
        return app(CurrentAgreement::class)->get(static fn (): ?self => self::query()
            ->orderByRaw('verified_at is null')
            ->orderByDesc('verified_at')
            ->orderByDesc('id')
            ->first());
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

    protected static function booted(): void
    {
        $forget = static function (): void {
            app(CurrentAgreement::class)->forget();
        };

        self::saved($forget);
        self::deleted($forget);
    }

    /**
     * e-conomic's value goes into varchar(255): a longer one must not fail the connect.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function grantedByName(): Attribute
    {
        return Attribute::set(static fn (?string $value): ?string => $value === null ? null : mb_substr($value, 0, 255));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function grantedByEmail(): Attribute
    {
        return Attribute::set(static fn (?string $value): ?string => $value === null ? null : mb_substr($value, 0, 255));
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
            'currencies' => 'array',
            'currencies_refreshed_at' => 'datetime',
        ];
    }
}
