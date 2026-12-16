<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\MatchMethod;
use App\Jobs\EnsureAdhocMappingJob;
use App\Jobs\FindCustomerCandidatesJob;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;

/**
 * Queues what each client needs to get linked: the ad hoc link for an ad hoc client (or its
 * removal once the flag is off), the customer lookup for an unlinked one. Nothing for a client
 * already linked by a person, or while no agreement is connected.
 */
final readonly class QueueCustomerLinking
{
    /**
     * @param  iterable<SourceClient>  $clients
     */
    public function handle(iterable $clients): void
    {
        $agreement = EconomicAgreement::current();

        if ($agreement?->isConnected() !== true) {
            return;
        }

        foreach ($clients as $client) {
            if ($client->is_adhoc || $this->hasAdhocDefault($client, $agreement)) {
                dispatch(new EnsureAdhocMappingJob($client->id));
            } elseif (FindCustomerCandidates::needsLookup($client, $agreement)) {
                dispatch(new FindCustomerCandidatesJob($client->id));
            }
        }
    }

    /**
     * Every ad hoc client (and any still linked to the ad hoc customer): after the setting or
     * the agreement changed.
     */
    public function adhocClients(): void
    {
        $this->handle(SourceClient::query()
            ->where('is_adhoc', true)
            ->orWhereHas('activeMapping', static fn ($query) => $query->where('match_method', MatchMethod::AdhocDefault))
            ->lazyById());
    }

    private function hasAdhocDefault(SourceClient $client, EconomicAgreement $agreement): bool
    {
        return CustomerMapping::query()
            ->where('source_client_id', $client->id)
            ->where('economic_agreement_id', $agreement->id)
            ->whereNull('invalidated_at')
            ->where('match_method', MatchMethod::AdhocDefault)
            ->exists();
    }
}
