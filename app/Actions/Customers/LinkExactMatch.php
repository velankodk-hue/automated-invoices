<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\MatchMethod;
use App\Enums\Permission;
use App\Models\CustomerMapping;
use App\Models\SourceClient;
use App\Models\User;
use App\Services\Customers\Data\CustomerCandidate;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Resources\CustomersApi;
use Illuminate\Support\Facades\Gate;

/**
 * Links one client to its single exact candidate, for "Link all exact matches". The stored
 * candidates may be old (the client's name or email changed, or they came from another
 * agreement), so the customer is fetched again and must still be an exact, unbarred match.
 * A client linked meanwhile is left alone.
 */
final readonly class LinkExactMatch
{
    public function __construct(
        private CustomersApi $customers,
        private LinkCustomer $linkCustomer,
    ) {}

    /**
     * @return CustomerMapping|null the new link; null when the candidate is no longer an exact match
     */
    public function handle(User $actor, SourceClient $client): ?CustomerMapping
    {
        Gate::forUser($actor)->authorize(Permission::CustomersLink->value);

        $match = self::exactMatch($client);

        if (! $match instanceof CustomerCandidate) {
            return null;
        }

        $customer = $this->customers->find($match->number);

        if (! $customer instanceof CustomerData || $customer->barred || ! FindCustomerCandidates::isExact($client, $customer)) {
            return null;
        }

        return $this->linkCustomer->handle($actor, $client, $customer->customerNumber, MatchMethod::AutoExact, $customer, replaceable: []);
    }

    /** The one exact match a client's candidates hold, when exactly one and not barred. */
    public static function exactMatch(SourceClient $client): ?CustomerCandidate
    {
        $exact = array_values(array_filter($client->candidates(), static fn (CustomerCandidate $candidate): bool => $candidate->exact));

        return count($exact) === 1 && $exact[0]->isLinkableExactMatch() ? $exact[0] : null;
    }
}
