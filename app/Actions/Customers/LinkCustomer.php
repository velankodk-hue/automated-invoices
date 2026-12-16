<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Blockers\RaisedBlockers;
use App\Enums\AuditEvent;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Enums\MatchMethod;
use App\Enums\Permission;
use App\Events\CustomerLinked;
use App\Events\CustomerMappingInvalidated;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Models\User;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Resources\CustomersApi;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Links a client to an e-conomic customer on the current agreement, after checking with
 * e-conomic that the customer exists and isn't barred. Linking an already linked client is a
 * relink: the old mapping is invalidated and kept for history. Several clients may share one
 * customer. Clears rule 11 (customer invalid) on the client's hires; the CustomerLinked event
 * re-checks all of them.
 */
final readonly class LinkCustomer
{
    public function __construct(
        private CustomersApi $customers,
        private RaisedBlockers $raisedBlockers,
    ) {}

    /**
     * @param  User|null  $actor  null for the system (auto_exact, adhoc_default)
     * @param  CustomerData|null  $verified  the customer as e-conomic just returned it, which saves asking again
     * @param  list<MatchMethod>|null  $replaceable  for automatic links: the link methods this one may
     *                                               replace, checked under the lock ([] = only an unlinked client). A link that may not be
     *                                               replaced is returned unchanged. Null (a person's choice) replaces any link.
     *
     * @throws ValidationException when there is no agreement, or the customer is missing or barred
     */
    public function handle(?User $actor, SourceClient $client, int $customerNumber, MatchMethod $method, ?CustomerData $verified = null, ?array $replaceable = null): CustomerMapping
    {
        if ($actor instanceof User) {
            Gate::forUser($actor)->authorize(Permission::CustomersLink->value);
        }

        $agreement = EconomicAgreement::current()
            ?? throw ValidationException::withMessages(['customer' => __('Connect e-conomic before linking clients.')]);

        $customer = $verified instanceof CustomerData && $verified->customerNumber === $customerNumber
            ? $verified
            : $this->customers->find($customerNumber);

        if (! $customer instanceof CustomerData) {
            throw ValidationException::withMessages(['customer' => __('Customer :number does not exist in e-conomic.', ['number' => $customerNumber])]);
        }

        if ($customer->barred) {
            throw ValidationException::withMessages(['customer' => __('Customer :number is barred in e-conomic.', ['number' => $customerNumber])]);
        }

        return DB::transaction(function () use ($actor, $client, $agreement, $customer, $method, $replaceable): CustomerMapping {
            $locked = SourceClient::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();
            $previous = CustomerMapping::query()
                ->where('source_client_id', $locked->id)
                ->where('economic_agreement_id', $agreement->id)
                ->whereNull('invalidated_at')
                ->lockForUpdate()
                ->first();

            if ($previous instanceof CustomerMapping && $replaceable !== null && ! in_array($previous->match_method, $replaceable, true)) {
                // Linked by a person (or otherwise) while the automatic link was being worked out.
                return $previous;
            }

            if ($previous instanceof CustomerMapping && $previous->economic_customer_number === $customer->customerNumber && $previous->match_method === $method) {
                // Nothing to change but the name e-conomic shows today.
                $previous->forceFill(['economic_customer_name' => $customer->name])->save();

                return $previous;
            }

            $now = CarbonImmutable::now();

            if ($previous instanceof CustomerMapping) {
                $previous->forceFill([
                    'invalidated_at' => $now,
                    'invalidated_reason' => __('Relinked to customer :number', ['number' => $customer->customerNumber]),
                ])->save();
            }

            $mapping = CustomerMapping::query()->create([
                'source_client_id' => $locked->id,
                'economic_agreement_id' => $agreement->id,
                'economic_customer_number' => $customer->customerNumber,
                'economic_customer_name' => $customer->name,
                'match_method' => $method,
                'linked_by' => $actor?->id,
                'linked_at' => $now,
            ]);

            $itemIds = array_values(array_map(intval(...), BillableItem::query()->where('source_client_id', $locked->id)->pluck('id')->all()));
            $this->raisedBlockers->clear($itemIds, BlockerType::CustomerInvalidInEconomic, BlockerResolution::Fixed, $actor?->id);

            Audit::record(AuditEvent::CustomerLinked, $locked, [
                'customer_number' => $customer->customerNumber,
                'customer_name' => $customer->name,
                'match_method' => $method->value,
                ...($previous instanceof CustomerMapping ? ['previous_customer_number' => $previous->economic_customer_number] : []),
            ], $actor);

            if ($previous instanceof CustomerMapping) {
                CustomerMappingInvalidated::dispatch($previous);
            }

            CustomerLinked::dispatch($mapping);

            return $mapping;
        });
    }
}
