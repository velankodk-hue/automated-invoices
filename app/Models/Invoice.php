<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\StoresMicroseconds;
use App\Support\Money;
use Brick\Money\Money as BrickMoney;
use Carbon\CarbonImmutable;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Snapshot of the draft invoice sent to e-conomic for one billable item.
 *
 * @property int $id
 * @property string $ulid
 * @property int $billable_item_id
 * @property int $economic_agreement_id
 * @property int $economic_customer_number
 * @property InvoiceStatus $status
 * @property int|null $economic_draft_number
 * @property int|null $economic_booked_number
 * @property string $reference
 * @property CarbonImmutable $invoice_date
 * @property CarbonImmutable|null $due_date
 * @property string $currency
 * @property int $payment_terms_number
 * @property int $vat_zone_number
 * @property int $layout_number
 * @property string $recipient_name
 * @property string|null $recipient_address
 * @property string|null $heading
 * @property int $net_minor
 * @property int $vat_minor
 * @property int $gross_minor
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $last_attempt_at
 * @property CarbonImmutable|null $draft_created_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['billable_item_id', 'economic_agreement_id', 'economic_customer_number', 'status', 'economic_draft_number', 'economic_booked_number', 'reference', 'invoice_date', 'due_date', 'currency', 'payment_terms_number', 'vat_zone_number', 'layout_number', 'recipient_name', 'recipient_address', 'heading', 'net_minor', 'vat_minor', 'gross_minor', 'attempts', 'last_error', 'last_attempt_at', 'draft_created_at'])]
#[RouteKey('ulid')]
final class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    use HasUlids;
    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'status' => InvoiceStatus::Pending->value,
        'attempts' => 0,
        'economic_draft_number' => null,
        'economic_booked_number' => null,
        'due_date' => null,
        'recipient_address' => null,
        'heading' => null,
        'last_error' => null,
        'last_attempt_at' => null,
        'draft_created_at' => null,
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
     * @return BelongsTo<BillableItem, $this>
     */
    public function billableItem(): BelongsTo
    {
        return $this->belongsTo(BillableItem::class);
    }

    /**
     * @return BelongsTo<EconomicAgreement, $this>
     */
    public function economicAgreement(): BelongsTo
    {
        return $this->belongsTo(EconomicAgreement::class);
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function net(): BrickMoney
    {
        return Money::fromMinor($this->net_minor, $this->currency);
    }

    public function vat(): BrickMoney
    {
        return Money::fromMinor($this->vat_minor, $this->currency);
    }

    public function gross(): BrickMoney
    {
        return Money::fromMinor($this->gross_minor, $this->currency);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billable_item_id' => 'integer',
            'economic_agreement_id' => 'integer',
            'economic_customer_number' => 'integer',
            'status' => InvoiceStatus::class,
            'economic_draft_number' => 'integer',
            'economic_booked_number' => 'integer',
            'invoice_date' => 'date',
            'due_date' => 'date',
            'payment_terms_number' => 'integer',
            'vat_zone_number' => 'integer',
            'layout_number' => 'integer',
            'net_minor' => 'integer',
            'vat_minor' => 'integer',
            'gross_minor' => 'integer',
            'attempts' => 'integer',
            'last_attempt_at' => 'datetime',
            'draft_created_at' => 'datetime',
        ];
    }
}
