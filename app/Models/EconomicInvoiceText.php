<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EconomicInvoiceKind;
use App\Models\Concerns\StoresMicroseconds;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * One e-conomic invoice in the duplicate-check index: only what the search needs and shows.
 * Pruned once every source's duplicate_check_until has passed.
 *
 * @property int $id
 * @property int $economic_agreement_id
 * @property EconomicInvoiceKind $kind
 * @property int $invoice_number
 * @property CarbonImmutable $invoice_date
 * @property int|null $customer_number
 * @property string|null $customer_name
 * @property int $net_amount_minor
 * @property string $currency
 * @property string $search_text
 * @property CarbonImmutable $indexed_at
 */
#[Fillable(['economic_agreement_id', 'kind', 'invoice_number', 'invoice_date', 'customer_number', 'customer_name', 'net_amount_minor', 'currency', 'search_text', 'indexed_at'])]
#[WithoutTimestamps]
final class EconomicInvoiceText extends Model
{
    use StoresMicroseconds;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'economic_agreement_id' => 'integer',
            'kind' => EconomicInvoiceKind::class,
            'invoice_number' => 'integer',
            'invoice_date' => 'date',
            'customer_number' => 'integer',
            'net_amount_minor' => 'integer',
            'indexed_at' => 'datetime',
        ];
    }
}
