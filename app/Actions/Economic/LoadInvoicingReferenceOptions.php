<?php

declare(strict_types=1);

namespace App\Actions\Economic;

use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicException;

/**
 * The dropdown options (value => label) for Settings → Invoicing defaults, from e-conomic's
 * cached reference data. Barred products are left out: they can't be invoiced.
 */
final readonly class LoadInvoicingReferenceOptions
{
    public function __construct(private EconomicReferenceData $referenceData) {}

    /**
     * @return array{layouts: array<int, string>, paymentTerms: array<int, string>, vatZones: array<int, string>, customerGroups: array<int, string>, products: array<string, string>}
     *
     * @throws EconomicException
     */
    public function handle(): array
    {
        $options = [
            'layouts' => [],
            'paymentTerms' => [],
            'vatZones' => [],
            'customerGroups' => [],
            'products' => [],
        ];

        foreach ($this->referenceData->layouts() as $layout) {
            $options['layouts'][$layout->number] = $this->label($layout->number, $layout->name);
        }

        foreach ($this->referenceData->paymentTerms() as $terms) {
            $options['paymentTerms'][$terms->number] = $this->label($terms->number, $terms->name);
        }

        foreach ($this->referenceData->vatZones() as $zone) {
            $options['vatZones'][$zone->number] = $this->label($zone->number, $zone->name);
        }

        foreach ($this->referenceData->customerGroups() as $group) {
            $options['customerGroups'][$group->number] = $this->label($group->number, $group->name);
        }

        foreach ($this->referenceData->products() as $product) {
            if (! $product->barred) {
                $options['products'][$product->productNumber] = $this->label($product->productNumber, $product->name);
            }
        }

        return $options;
    }

    private function label(int|string $number, string $name): string
    {
        return $number.' · '.$name;
    }
}
