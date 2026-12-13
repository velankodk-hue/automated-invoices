<?php

declare(strict_types=1);

namespace App\Services\Economic;

use App\Enums\CustomerAvailability;
use App\Services\Economic\Data\CurrencyData;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\CustomerGroupData;
use App\Services\Economic\Data\LayoutData;
use App\Services\Economic\Data\PaymentTermsData;
use App\Services\Economic\Data\ProductData;
use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\Exceptions\EconomicNotConnectedException;
use App\Services\Economic\Resources\CustomersApi;
use App\Services\Economic\Support\CredentialsResolver;
use App\Services\Economic\Support\Fields;
use Illuminate\Support\Facades\Cache;

/**
 * Reference lists, cached per agreement (config economic.reference_cache_minutes) so
 * dropdowns and blocker checks don't call e-conomic each time. refresh() forgets them.
 * Also the "does this customer still exist" answers that Settings → Invoicing defaults
 * needs, for the same time; linking and creating customers use CustomersApi, uncached.
 *
 * The cache holds e-conomic's plain JSON objects, never the DTOs: the cache store refuses
 * to unserialize objects (config cache.serializable_classes), so DTOs are built after reading.
 */
final readonly class EconomicReferenceData
{
    private const array LISTS = ['vat-zones', 'payment-terms', 'layouts', 'products', 'currencies', 'customer-groups'];

    /** Part of every customer answer's key; refresh() bumps it, which orphans all old answers at once. */
    private const string CUSTOMER_GENERATION = 'customer-generation';

    public function __construct(
        private CredentialsResolver $resolver,
        private EconomicClient $client,
        private CustomersApi $customers,
    ) {}

    /**
     * Whether every given list is cached, so reading them won't call e-conomic.
     *
     * @param  list<string>  $lists  e.g. ['layouts', 'products']
     */
    public function isCached(array $lists): bool
    {
        $scope = $this->resolver->scope();

        if ($scope === null) {
            return false;
        }

        return array_all($lists, fn (string $list) => Cache::has($this->key($list, $scope)));
    }

    /**
     * Whether the customer exists and isn't barred, as e-conomic said within the cache time.
     * $fresh asks e-conomic now (Save must not accept a stale answer) and caches what it says.
     */
    public function customerAvailability(int $customerNumber, bool $fresh = false): CustomerAvailability
    {
        $scope = $this->resolver->scope() ?? throw new EconomicNotConnectedException(__('e-conomic is not connected. Connect it in Settings → e-conomic connection.'));
        $generation = Cache::get($this->key(self::CUSTOMER_GENERATION, $scope));
        $key = $this->key(sprintf('customer:%d:%d', is_int($generation) ? $generation : 0, $customerNumber), $scope);
        $ttl = now()->addMinutes((int) config('economic.reference_cache_minutes'));

        if ($fresh) {
            $availability = $this->askCustomerAvailability($customerNumber);
            Cache::put($key, $availability->value, $ttl);

            return $availability;
        }

        return CustomerAvailability::from(Cache::remember($key, $ttl, fn (): string => $this->askCustomerAvailability($customerNumber)->value));
    }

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

        // Kept forever: a generation that expired would restart at 0 and revive old answers.
        $generationKey = $this->key(self::CUSTOMER_GENERATION, $scope);
        if (Cache::increment($generationKey) === false) {
            Cache::forever($generationKey, 1);
        }
    }

    private function askCustomerAvailability(int $customerNumber): CustomerAvailability
    {
        $customer = $this->customers->find($customerNumber);

        return match (true) {
            ! $customer instanceof CustomerData => CustomerAvailability::Missing,
            $customer->barred => CustomerAvailability::Barred,
            default => CustomerAvailability::Active,
        };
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
