<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Resources\CustomersApi;
use Illuminate\Support\Facades\Gate;

/**
 * A person's customer search in the Link modal, run when they submit it: a number looks the
 * customer up, an email matches exactly, anything else searches names (at most 5).
 */
final readonly class SearchCustomers
{
    public function __construct(private CustomersApi $customers) {}

    /**
     * @return list<CustomerData>
     */
    public function handle(User $actor, string $query): array
    {
        Gate::forUser($actor)->authorize(Permission::CustomersLink->value);

        $query = trim($query);

        return match (true) {
            $query === '' => [],
            ctype_digit($query) && strlen($query) <= 9 => $this->byNumber((int) $query),
            str_contains($query, '@') => array_slice($this->customers->findAllByEmail($query), 0, FindCustomerCandidates::MAX_CANDIDATES),
            default => $this->customers->searchByName($query),
        };
    }

    /**
     * @return list<CustomerData>
     */
    private function byNumber(int $number): array
    {
        $customer = $this->customers->find($number);

        return $customer instanceof CustomerData ? [$customer] : [];
    }
}
