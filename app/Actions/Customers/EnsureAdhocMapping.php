<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\MatchMethod;
use App\Jobs\FindCustomerCandidatesJob;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Settings\InvoicingSettings;
use App\Support\Monitoring\Scrubber;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * An ad hoc client is invoiced to the settings' ad hoc customer (adhoc_default), on whichever
 * agreement is current. A link a person chose is left alone; switching the ad hoc flag off
 * removes only the automatic link.
 */
final readonly class EnsureAdhocMapping
{
    public function __construct(
        private LinkCustomer $linkCustomer,
        private UnlinkCustomer $unlinkCustomer,
        private InvoicingSettings $settings,
    ) {}

    public function handle(SourceClient $client): void
    {
        $agreement = EconomicAgreement::current();

        if (! $agreement instanceof EconomicAgreement) {
            return;
        }

        $mapping = CustomerMapping::query()
            ->where('source_client_id', $client->id)
            ->where('economic_agreement_id', $agreement->id)
            ->whereNull('invalidated_at')
            ->first();

        $automatic = $mapping instanceof CustomerMapping && $mapping->match_method === MatchMethod::AdhocDefault;

        if (! $client->is_adhoc) {
            if ($automatic) {
                $this->unlinkCustomer->handle(null, $client, __('No longer an ad hoc client'), MatchMethod::AdhocDefault);
                // Now an ordinary client: look for its own customer.
                dispatch(new FindCustomerCandidatesJob($client->id));
            }

            return;
        }

        $number = $this->settings->adhoc_customer_number;

        if ($number <= 0 || ($mapping instanceof CustomerMapping && ! $automatic) || ($automatic && $mapping->economic_customer_number === $number)) {
            return;
        }

        try {
            $this->linkCustomer->handle(null, $client, $number, MatchMethod::AdhocDefault, replaceable: [MatchMethod::AdhocDefault]);
        } catch (ValidationException $exception) {
            // The setting points at a missing or barred customer: Settings shows the problem, and
            // the client stays unlinked (rule 7) until it is fixed.
            Log::warning('Ad hoc client not linked.', ['client_id' => $client->id, 'customer_number' => $number, 'error' => Scrubber::throwableMessage($exception)]);
        }
    }
}
