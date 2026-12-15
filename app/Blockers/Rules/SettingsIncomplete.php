<?php

declare(strict_types=1);

namespace App\Blockers\Rules;

use App\Blockers\Contracts\BlockerRule;
use App\Blockers\Data\BlockerViolation;
use App\Blockers\Data\EvaluationContext;
use App\Enums\BlockerType;
use App\Models\BillableItem;

/** Rule 2: a default the draft needs is missing, or the hire's source has no cut-over date. */
final class SettingsIncomplete implements BlockerRule
{
    /** Missing setting => label translation key, for the message shown in the sheet. */
    public const array LABELS = [
        'layout' => 'Layout',
        'payment_terms' => 'Payment terms',
        'vat_zone' => 'VAT zone',
        'product_international' => 'Product, international',
        'product_domestic' => 'Product, domestic',
        'product_merchant_charge' => 'Product, merchant charge',
        'adhoc_customer' => 'Ad hoc customer number',
        'cut_over_date' => 'Cut-over date',
    ];

    public function type(): BlockerType
    {
        return BlockerType::SettingsIncomplete;
    }

    public function appliesTo(BillableItem $item, EvaluationContext $context): bool
    {
        return true;
    }

    public function evaluate(BillableItem $item, EvaluationContext $context): array
    {
        $settings = $context->settings;
        $missing = array_keys(array_filter([
            'layout' => $settings->default_layout_number === null,
            'payment_terms' => $settings->default_payment_terms_number === null,
            'vat_zone' => $settings->default_vat_zone_number === null,
            'product_international' => trim($settings->product_international) === '',
            'product_domestic' => trim($settings->product_domestic) === '',
            'product_merchant_charge' => trim($settings->product_merchant_charge) === '',
            'adhoc_customer' => $settings->adhoc_customer_number <= 0,
            'cut_over_date' => $context->source($item)->cut_over_date === null,
        ]));

        if ($missing === []) {
            return [];
        }

        return [new BlockerViolation($this->type(), null, 'Settings are incomplete: :missing.', ['missing' => implode(', ', $missing)], ['missing' => $missing])];
    }
}
