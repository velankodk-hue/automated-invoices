<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Enums\CustomerAvailability;
use App\Services\Economic\Data\CustomerGroupData;
use App\Services\Economic\Data\LayoutData;
use App\Services\Economic\Data\PaymentTermsData;
use App\Services\Economic\Data\ProductData;
use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicException;

/**
 * Which invoicing defaults don't exist (any more) in e-conomic. Used before saving and to
 * flag saved values that went stale, e.g. a deleted layout. Empty values are not checked.
 * Everything it reads is cached per agreement (EconomicReferenceData), the customer too.
 */
final readonly class CheckInvoicingDefaults
{
    public const array PRODUCT_FIELDS = ['product_international', 'product_domestic', 'product_merchant_charge'];

    public function __construct(private EconomicReferenceData $referenceData) {}

    /**
     * @param  array<string, int|string|bool|null>  $values  keyed like InvoicingSettings (other keys are ignored)
     * @param  bool  $freshCustomer  ask e-conomic about the ad hoc customer now instead of using the cached answer (Save)
     * @return array<string, string> field => problem
     *
     * @throws EconomicException when e-conomic can't be asked
     */
    public function handle(array $values, bool $freshCustomer = false): array
    {
        $problems = [];

        $layout = $this->intValue($values, 'default_layout_number');
        if ($layout !== null && ! in_array($layout, array_map(fn (LayoutData $item): int => $item->number, $this->referenceData->layouts()), true)) {
            $problems['default_layout_number'] = __('Layout :number no longer exists in e-conomic.', ['number' => $layout]);
        }

        $terms = $this->intValue($values, 'default_payment_terms_number');
        if ($terms !== null && ! in_array($terms, array_map(fn (PaymentTermsData $item): int => $item->number, $this->referenceData->paymentTerms()), true)) {
            $problems['default_payment_terms_number'] = __('Payment terms :number no longer exist in e-conomic.', ['number' => $terms]);
        }

        $zone = $this->intValue($values, 'default_vat_zone_number');
        if ($zone !== null && ! in_array($zone, array_map(fn (VatZoneData $item): int => $item->number, $this->referenceData->vatZones()), true)) {
            $problems['default_vat_zone_number'] = __('VAT zone :number no longer exists in e-conomic.', ['number' => $zone]);
        }

        $group = $this->intValue($values, 'customer_group_number');
        if ($group !== null && ! in_array($group, array_map(fn (CustomerGroupData $item): int => $item->number, $this->referenceData->customerGroups()), true)) {
            $problems['customer_group_number'] = __('Customer group :number no longer exists in e-conomic.', ['number' => $group]);
        }

        $products = [];
        foreach ($this->referenceData->products() as $product) {
            $products[$product->productNumber] = $product;
        }

        foreach (self::PRODUCT_FIELDS as $field) {
            $number = isset($values[$field]) ? trim((string) $values[$field]) : '';
            if ($number === '') {
                continue;
            }

            $product = $products[$number] ?? null;
            if (! $product instanceof ProductData) {
                $problems[$field] = __('Product :number no longer exists in e-conomic.', ['number' => $number]);
            } elseif ($product->barred) {
                $problems[$field] = __('Product :number is barred in e-conomic.', ['number' => $number]);
            }
        }

        $customerNumber = $this->intValue($values, 'adhoc_customer_number');
        if ($customerNumber !== null) {
            $problem = match ($this->referenceData->customerAvailability($customerNumber, $freshCustomer)) {
                CustomerAvailability::Missing => __('Customer :number no longer exists in e-conomic.', ['number' => $customerNumber]),
                CustomerAvailability::Barred => __('Customer :number is barred in e-conomic.', ['number' => $customerNumber]),
                CustomerAvailability::Active => null,
            };

            if ($problem !== null) {
                $problems['adhoc_customer_number'] = $problem;
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, int|string|bool|null>  $values
     */
    private function intValue(array $values, string $key): ?int
    {
        $value = $values[$key] ?? null;

        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }
}
