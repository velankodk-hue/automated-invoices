<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceLineKind;
use App\Models\Concerns\StoresMicroseconds;
use Database\Factories\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an invoice: the hire, or the merchant charge (product 1007).
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $line_number
 * @property InvoiceLineKind $kind
 * @property string $product_number
 * @property string $description
 * @property string $quantity
 * @property int $unit_net_price_minor
 * @property int $discount_bps
 * @property int $total_net_minor
 */
#[Fillable(['invoice_id', 'line_number', 'kind', 'product_number', 'description', 'quantity', 'unit_net_price_minor', 'discount_bps', 'total_net_minor'])]
#[WithoutTimestamps]
final class InvoiceLine extends Model
{
    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    use StoresMicroseconds;

    /**
     * Mirrors the column defaults, so a new model has them before it is reloaded.
     *
     * @var array<string, string|int|bool|null>
     */
    protected $attributes = [
        'discount_bps' => 0,
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'line_number' => 'integer',
            'kind' => InvoiceLineKind::class,
            'quantity' => 'decimal:2',
            'unit_net_price_minor' => 'integer',
            'discount_bps' => 'integer',
            'total_net_minor' => 'integer',
        ];
    }
}
