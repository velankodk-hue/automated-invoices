<?php

declare(strict_types=1);

namespace App\Services\Economic\Resources;

use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\NewCustomerData;
use App\Services\Economic\EconomicClient;
use App\Services\Economic\Exceptions\EconomicNotFoundException;
use App\Services\Economic\Support\EconomicFilter;
use Illuminate\Database\Eloquent\Model;

/**
 * Customers are never cached: linking and creating must see e-conomic as it is now.
 */
final readonly class CustomersApi
{
    private const int NAME_SEARCH_LIMIT = 5;

    public function __construct(private EconomicClient $client) {}

    public function find(int $customerNumber, ?Model $loggable = null): ?CustomerData
    {
        try {
            return CustomerData::fromFields($this->client->get('/customers/'.$customerNumber, [], $loggable)->fields());
        } catch (EconomicNotFoundException) {
            return null;
        }
    }

    /**
     * The first customer with exactly this email.
     */
    public function findByEmail(string $email): ?CustomerData
    {
        $customers = $this->client->get('/customers', ['filter' => EconomicFilter::eq('email', trim($email))])->collection();

        return $customers === [] ? null : CustomerData::fromFields($customers[0]);
    }

    /**
     * Every customer with exactly this email (several customers may share one).
     *
     * @return list<CustomerData>
     */
    public function findAllByEmail(string $email): array
    {
        return array_map(
            CustomerData::fromFields(...),
            $this->client->get('/customers', ['filter' => EconomicFilter::eq('email', trim($email))])->collection(),
        );
    }

    /**
     * Up to five customers whose name contains $name.
     *
     * @return list<CustomerData>
     */
    public function searchByName(string $name): array
    {
        $customers = $this->client->get('/customers', [
            'filter' => EconomicFilter::like('name', trim($name)),
            'pagesize' => self::NAME_SEARCH_LIMIT,
        ])->collection();

        return array_map(CustomerData::fromFields(...), array_slice($customers, 0, self::NAME_SEARCH_LIMIT));
    }

    /**
     * Returns the created customer, including the number e-conomic assigned when none was given.
     */
    public function create(NewCustomerData $customer): CustomerData
    {
        return CustomerData::fromFields($this->client->post('/customers', $customer->toPayload())->fields());
    }
}
