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
use App\Services\Economic\Support\CredentialsResolver;
use App\Services\Economic\Support\Fields;
use Illuminate\Support\Facades\Cache;

/**
 * Reference lists, cached per agreement (config economic.reference_cache_minutes) so
 * dropdowns and blocker checks don't call e-conomic each time. refresh() forgets them.
 *
 * The cache holds e-conomic's plain JSON objects, never the DTOs: the cache store refuses
 * to unserialize objects (config cache.serializable_classes), so DTOs are built after reading.
 */
final readonly class EconomicReferenceData
{
    private const array LISTS = ['vat-zones', 'payment-terms', 'layouts', 'products', 'currencies', 'customer-groups'];

    public function __construct(
        private CredentialsResolver $resolver,
        private EconomicClient $client,
    ) {}

    /**
     * @return list<VatZoneData>
     */
    public function vatZones(): array
    {
        return array_map(VatZoneData::fromFields(...), $this->remember('vat-zones'));
    }

    /**
     * @return list<PaymentTermsData>
     */
    public function paymentTerms(): array
    {
        return array_map(PaymentTermsData::fromFields(...), $this->remember('payment-terms'));
    }

    /**
     * Layouts that are not deleted.
     *
     * @return list<LayoutData>
     */
    public function layouts(): array
    {
        return array_values(array_filter(
            array_map(LayoutData::fromFields(...), $this->remember('layouts')),
            static fn (LayoutData $layout): bool => ! $layout->deleted,
        ));
    }

    /**
     * @return list<ProductData>
     */
    public function products(): array
    {
        return array_map(ProductData::fromFields(...), $this->remember('products'));
    }

    /**
     * @return list<CurrencyData>
     */
    public function currencies(): array
    {
        return array_map(CurrencyData::fromFields(...), $this->remember('currencies'));
    }

    /**
     * @return list<CustomerGroupData>
     */
    public function customerGroups(): array
    {
        return array_map(CustomerGroupData::fromFields(...), $this->remember('customer-groups'));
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
     * The list's objects, from the cache or from e-conomic (the list name is its endpoint).
     *
     * @return list<Fields>
     */
    private function remember(string $list): array
    {
        $raw = Cache::remember(
            $this->key($list),
            now()->addMinutes((int) config('economic.reference_cache_minutes')),
            fn (): array => array_map(static fn (Fields $fields): array => $fields->data, $this->client->all('/'.$list)),
        );

        return array_map(static fn (array $item): Fields => new Fields($item), $raw);
    }

    private function key(string $list, ?string $scope = null): string
    {
        $scope ??= $this->resolver->scope() ?? throw new EconomicNotConnectedException(__('e-conomic is not connected. Connect it in Settings → e-conomic connection.'));

        return sprintf('economic:%s:reference:%s', $scope, $list);
    }
}
