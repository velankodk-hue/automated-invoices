<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConfigSource;
use App\Enums\InvoiceStatus;
use App\Models\Concerns\HasUlidRouteKeys;
use App\Models\Concerns\StoresMicroseconds;
use App\Services\Invoicing\Data\PostalAddress;
use App\Support\Money;
use Brick\Money\Money as BrickMoney;
use Carbon\CarbonImmutable;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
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
 * @property string|null $customer_name the customer's name in e-conomic when the draft was built
 * @property InvoiceStatus $status
 * @property int|null $economic_draft_number
 * @property int|null $economic_booked_number
 * @property string $reference
 * @property string|null $data_hash the hire's data hash the draft was built from
 * @property CarbonImmutable $invoice_date
 * @property CarbonImmutable|null $due_date
 * @property string $currency
 * @property int $payment_terms_number
 * @property ConfigSource|null $payment_terms_source
 * @property int $vat_zone_number
 * @property ConfigSource|null $vat_zone_source
 * @property int $layout_number
 * @property ConfigSource|null $layout_source
 * @property string $recipient_name
 * @property string|null $recipient_street
 * @property string|null $recipient_zip
 * @property string|null $recipient_city
 * @property string|null $recipient_country_code
 * @property string|null $heading
 * @property int $net_minor
 * @property int $vat_minor
 * @property int $gross_minor
 * @property int $expected_net_minor the net of our own lines
 * @property CarbonImmutable|null $total_mismatch_at e-conomic's net differs from ours
 * @property CarbonImmutable|null $vat_unexpected_at e-conomic added VAT
 * @property int $attempts
 * @property string|null $last_error English, for the log
 * @property string|null $last_error_key translation key of the error a person sees
 * @property array<string, string|int>|null $last_error_params
 * @property CarbonImmutable|null $last_attempt_at
 * @property CarbonImmutable|null $draft_created_at
 * @property CarbonImmutable|null $change_reviewed_at
 * @property int|null $change_reviewed_by
 * @property string|null $change_review_note
 * @property-read BillableItem $billableItem
 * @property-read EconomicAgreement $economicAgreement
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['billable_item_id', 'economic_agreement_id', 'economic_customer_number', 'customer_name', 'status', 'economic_draft_number', 'economic_booked_number', 'reference', 'data_hash', 'invoice_date', 'due_date', 'currency', 'payment_terms_number', 'payment_terms_source', 'vat_zone_number', 'vat_zone_source', 'layout_number', 'layout_source', 'recipient_name', 'recipient_street', 'recipient_zip', 'recipient_city', 'recipient_country_code', 'heading', 'net_minor', 'vat_minor', 'gross_minor', 'expected_net_minor', 'total_mismatch_at', 'vat_unexpected_at', 'attempts', 'last_error', 'last_error_key', 'last_error_params', 'last_attempt_at', 'draft_created_at', 'change_reviewed_at', 'change_reviewed_by', 'change_review_note'])]
#[RouteKey('ulid')]
final class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    use HasUlidRouteKeys;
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
        'customer_name' => null,
        'data_hash' => null,
        'payment_terms_source' => null,
        'vat_zone_source' => null,
        'layout_source' => null,
        'recipient_street' => null,
        'recipient_zip' => null,
        'recipient_city' => null,
        'recipient_country_code' => null,
        'heading' => null,
        'expected_net_minor' => 0,
        'total_mismatch_at' => null,
        'vat_unexpected_at' => null,
        'change_reviewed_at' => null,
        'change_reviewed_by' => null,
        'change_review_note' => null,
        'last_error' => null,
        'last_error_key' => null,
        'last_error_params' => null,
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
     * Stores the error a person sees as a key and values, so it shows in their language;
     * last_error keeps the English text (or the original error) for logs.
     *
     * @param  array<string, string|int>  $params
     */
    public function recordError(string $key, array $params = [], ?string $detail = null): static
    {
        return $this->forceFill([
            'last_error' => mb_substr($detail ?? __($key, $params, 'en'), 0, 2000),
            'last_error_key' => $key,
            'last_error_params' => $params === [] ? null : $params,
        ]);
    }

    /** The last error in the reader's language. */
    public function errorMessage(): ?string
    {
        if ($this->last_error_key === null) {
            return $this->last_error;
        }

        return __($this->last_error_key, array_map(strval(...), $this->last_error_params ?? []));
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changeReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'change_reviewed_by');
    }

    public function recipientAddress(): PostalAddress
    {
        return new PostalAddress($this->recipient_street, $this->recipient_zip, $this->recipient_city, $this->recipient_country_code);
    }

    public function expectedNet(): BrickMoney
    {
        return Money::fromMinor($this->expected_net_minor, $this->currency);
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
            'payment_terms_source' => ConfigSource::class,
            'vat_zone_number' => 'integer',
            'vat_zone_source' => ConfigSource::class,
            'layout_number' => 'integer',
            'layout_source' => ConfigSource::class,
            'net_minor' => 'integer',
            'vat_minor' => 'integer',
            'gross_minor' => 'integer',
            'expected_net_minor' => 'integer',
            'total_mismatch_at' => 'datetime',
            'vat_unexpected_at' => 'datetime',
            'change_reviewed_at' => 'datetime',
            'change_reviewed_by' => 'integer',
            'attempts' => 'integer',
            'last_attempt_at' => 'datetime',
            'last_error_params' => 'array',
            'draft_created_at' => 'datetime',
        ];
    }
}
