<?php

declare(strict_types=1);

namespace App\Services\Economic;

use App\Services\Economic\Data\CurrencyData;
use App\Services\Economic\Data\CustomerGroupData;
use App\Services\Economic\Data\LayoutData;
use App\Services\Economic\Data\PaymentTermsData;
use App\Services\Economic\Data\ProductData;
use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use App\Services\Economic\Resources\CurrenciesApi;
use App\Services\Economic\Resources\CustomerGroupsApi;
use App\Services\Economic\Resources\LayoutsApi;
use App\Services\Economic\Resources\PaymentTermsApi;
use App\Services\Economic\Resources\ProductsApi;
use App\Services\Economic\Resources\VatZonesApi;
use App\Services\Economic\Support\CredentialsResolver;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Reference lists, cached per agreement (config economic.reference_cache_minutes) so
 * dropdowns and blocker checks don't call e-conomic each time. refresh() forgets them.
 */
final readonly class EconomicReferenceData
{
    private const array LISTS = ['vat-zones', 'payment-terms', 'layouts', 'products', 'currencies', 'customer-groups'];

    public function __construct(
        private CredentialsResolver $resolver,
        private VatZonesApi $vatZones,
        private PaymentTermsApi $paymentTerms,
        private LayoutsApi $layouts,
        private ProductsApi $products,
        private CurrenciesApi $currencies,
        private CustomerGroupsApi $customerGroups,
    ) {}

    /**
     * @return list<VatZoneData>
     */
    public function vatZones(): array
    {
        return $this->remember('vat-zones', $this->vatZones->all(...));
    }

    /**
     * @return list<PaymentTermsData>
     */
    public function paymentTerms(): array
    {
        return $this->remember('payment-terms', $this->paymentTerms->all(...));
    }

    /**
     * Layouts that are not deleted.
     *
     * @return list<LayoutData>
     */
    public function layouts(): array
    {
        return $this->remember('layouts', fn (): array => array_values(array_filter(
            $this->layouts->all(),
            static fn (LayoutData $layout): bool => ! $layout->deleted,
        )));
    }

    /**
     * @return list<ProductData>
     */
    public function products(): array
    {
        return $this->remember('products', $this->products->all(...));
    }

    /**
     * @return list<CurrencyData>
     */
    public function currencies(): array
    {
        return $this->remember('currencies', $this->currencies->all(...));
    }

    /**
     * @return list<CustomerGroupData>
     */
    public function customerGroups(): array
    {
        return $this->remember('customer-groups', $this->customerGroups->all(...));
    }

    /**
     * Forget every cached list of the current agreement; the next read calls e-conomic.
     */
    public function refresh(): void
    {
        $scope = $this->resolver->scope();

        if ($scope === null) {
            return;
        }

        foreach (self::LISTS as $list) {
            Cache::forget($this->key($list, $scope));
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): list<T>  $load
     * @return list<T>
     */
    private function remember(string $list, Closure $load): array
    {
        /** @var list<T> */
        return Cache::remember($this->key($list), now()->addMinutes((int) config('economic.reference_cache_minutes')), $load);
    }

    private function key(string $list, ?string $scope = null): string
    {
        $scope ??= $this->resolver->scope() ?? throw new EconomicNotConnectedException(__('e-conomic is not connected. Connect it in Settings → e-conomic connection.'));

        return sprintf('economic:%s:reference:%s', $scope, $list);
    }
}
