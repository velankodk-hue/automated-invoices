<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\MatchMethod;
use App\Jobs\RecheckBlockersJob;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Services\Customers\Data\CustomerCandidate;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Resources\CustomersApi;
use App\Settings\InvoicingSettings;
use Carbon\CarbonImmutable;

/**
 * Looks for the e-conomic customer of an unlinked client (spec §1.6): by email (exact) and by
 * name (contains, at most 5). One customer with the exact name and email, not barred, is
 * linked automatically when the setting allows it; otherwise up to 5 candidates are stored on
 * the client and shown in rule 7. Barred customers are listed, marked, never linked.
 */
final readonly class FindCustomerCandidates
{
    public const int MAX_CANDIDATES = 5;

    public function __construct(
        private CustomersApi $customers,
        private LinkCustomer $linkCustomer,
        private InvoicingSettings $settings,
    ) {}

    /**
     * @return CustomerMapping|null the automatic link, when one was made
     */
    public function handle(SourceClient $client): ?CustomerMapping
    {
        $agreement = EconomicAgreement::current();

        if (! $agreement instanceof EconomicAgreement) {
            return null;
        }

        if (! self::needsLookup($client, $agreement)) {
            // Linked (or excluded) meanwhile: nothing to look up, but go-live's progress counts it done.
            $client->forceFill(['candidates_checked_at' => CarbonImmutable::now()])->save();

            return null;
        }

        $candidates = $this->search($client);

        if (EconomicAgreement::current()?->id !== $agreement->id) {
            // Switched to another agreement during the lookup: these are the old company's customers.
            return null;
        }
        $exact = array_values(array_filter($candidates, static fn (array $row): bool => $row['candidate']->exact));

        if ($this->settings->auto_link_customers && count($exact) === 1 && $exact[0]['candidate']->isLinkableExactMatch()) {
            $mapping = $this->linkCustomer->handle(null, $client, $exact[0]['customer']->customerNumber, MatchMethod::AutoExact, $exact[0]['customer'], replaceable: []);
            $client->forceFill(['customer_candidates' => null, 'candidates_checked_at' => CarbonImmutable::now()])->save();

            return $mapping;
        }

        $client->forceFill([
            'customer_candidates' => array_map(static fn (array $row): array => $row['candidate']->toArray(), $candidates),
            'candidates_checked_at' => CarbonImmutable::now(),
        ])->save();

        // Rule 7 shows the candidates in its context.
        dispatch(RecheckBlockersJob::forClient($client->id));

        return null;
    }

    /** Excluded and ad hoc clients get no lookup, nor does a client linked on the agreement. */
    public static function needsLookup(SourceClient $client, EconomicAgreement $agreement): bool
    {
        return ! $client->is_excluded
            && ! $client->is_adhoc
            && ! CustomerMapping::query()
                ->where('source_client_id', $client->id)
                ->where('economic_agreement_id', $agreement->id)
                ->whereNull('invalidated_at')
                ->exists();
    }

    /** The same name and the same email, ignoring case and surrounding spaces. */
    public static function isExact(SourceClient $client, CustomerData $customer): bool
    {
        $email = self::normalize($client->email);

        return $email !== ''
            && $email === self::normalize($customer->email)
            && self::normalize($client->name) === self::normalize($customer->name);
    }

    /**
     * Exact matches first, then email matches, then name matches; at most 5.
     *
     * @return list<array{customer: CustomerData, candidate: CustomerCandidate}>
     */
    private function search(SourceClient $client): array
    {
        /** @var array<int, array{customer: CustomerData, matched: list<string>}> $found */
        $found = [];
        // Sent as written: e-conomic may compare emails with case. Exactness ignores case locally.
        $email = trim((string) $client->email);
        $name = trim($client->name);

        if ($email !== '') {
            foreach ($this->customers->findAllByEmail($email) as $customer) {
                $found[$customer->customerNumber] = ['customer' => $customer, 'matched' => ['email']];
            }
        }

        if ($name !== '') {
            foreach ($this->customers->searchByName($name) as $customer) {
                $row = $found[$customer->customerNumber] ?? ['customer' => $customer, 'matched' => []];
                $row['matched'][] = 'name';
                $found[$customer->customerNumber] = $row;
            }
        }

        $rows = array_map(static fn (array $row): array => [
            'customer' => $row['customer'],
            'candidate' => CustomerCandidate::fromCustomer($row['customer'], $row['matched'], self::isExact($client, $row['customer'])),
        ], array_values($found));

        usort($rows, static fn (array $a, array $b): int => [! $a['candidate']->exact, ! in_array('email', $a['candidate']->matchedOn, true), $a['customer']->customerNumber]
            <=> [! $b['candidate']->exact, ! in_array('email', $b['candidate']->matchedOn, true), $b['customer']->customerNumber]);

        return array_slice($rows, 0, self::MAX_CANDIDATES);
    }

    private static function normalize(?string $value): string
    {
        return mb_strtolower(trim($value ?? ''));
    }
}
