<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\Permission;
use App\Jobs\LinkExactMatchJob;
use App\Models\EconomicAgreement;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Go-live matching's "Link all exact matches": queues a link for each unlinked client whose
 * candidates hold exactly one exact name and email match that isn't barred. Each one asks
 * e-conomic again (LinkExactMatch), so it runs on the queue, never in the web request.
 */
final readonly class LinkExactMatches
{
    /**
     * @return int the number of links queued
     *
     * @throws ValidationException without an agreement
     */
    public function handle(User $actor): int
    {
        Gate::forUser($actor)->authorize(Permission::CustomersLink->value);

        $agreement = EconomicAgreement::current()
            ?? throw ValidationException::withMessages(['customer' => __('Connect e-conomic before linking clients.')]);

        $queued = 0;

        foreach (RequestCustomerLookup::unlinked($agreement)->whereNotNull('customer_candidates')->lazyById() as $client) {
            if (LinkExactMatch::exactMatch($client) instanceof \App\Services\Customers\Data\CustomerCandidate) {
                dispatch(new LinkExactMatchJob($client->id, $actor->id));
                $queued++;
            }
        }

        return $queued;
    }
}
