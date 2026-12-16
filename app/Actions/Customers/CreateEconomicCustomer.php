<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Enums\AuditEvent;
use App\Enums\MatchMethod;
use App\Enums\Permission;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Models\User;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\Data\NewCustomerData;
use App\Services\Economic\Data\VatZoneData;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicException;
use App\Services\Economic\Exceptions\EconomicValidationException;
use App\Services\Economic\Resources\CustomersApi;
use App\Settings\InvoicingSettings;
use App\Support\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates an e-conomic customer for a client and links it (admin_created). Currency comes from
 * the source, payment terms, customer group and layout from the invoicing defaults, the VAT zone
 * from the person. The number is e-conomic's next free one unless a free number is typed.
 * The POST is sent once: a 400 shows e-conomic's message; after a timeout or 5xx the customer
 * may exist, so the person checks e-conomic instead of the app sending it again (phase 4 rule).
 */
final readonly class CreateEconomicCustomer
{
    public const string NUMBER_ASSIGN = 'assign';

    public const string NUMBER_TYPED = 'typed';

    public function __construct(
        private CustomersApi $customers,
        private EconomicReferenceData $referenceData,
        private InvoicingSettings $settings,
        private LinkCustomer $linkCustomer,
    ) {}

    /**
     * @param  array<string, mixed>  $input  name, email, vat_zone_number, number_mode, customer_number
     *
     * @throws ValidationException
     */
    public function handle(User $actor, SourceClient $client, array $input): CustomerMapping
    {
        Gate::forUser($actor)->authorize(Permission::CustomersCreate->value);
        Gate::forUser($actor)->authorize(Permission::CustomersLink->value);

        try {
            $vatZones = array_map(static fn (VatZoneData $zone): int => $zone->number, $this->referenceData->vatZones());
        } catch (EconomicException $exception) {
            throw ValidationException::withMessages(['customer' => __('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()])]);
        }

        /** @var array{name: string, email: string|null, vat_zone_number: int|string, number_mode: string, customer_number: int|string|null} $data */
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'vat_zone_number' => ['required', 'integer', Rule::in($vatZones)],
            'number_mode' => ['required', Rule::in([self::NUMBER_ASSIGN, self::NUMBER_TYPED])],
            'customer_number' => ['nullable', 'required_if:number_mode,'.self::NUMBER_TYPED, 'integer', 'min:1', 'max:999999999'],
        ])->validate();

        $paymentTerms = $this->settings->default_payment_terms_number;

        if ($paymentTerms === null || $this->settings->customer_group_number <= 0) {
            throw ValidationException::withMessages(['customer' => __('Complete the invoicing defaults (payment terms, customer group) before creating customers.')]);
        }

        // Two submits (two tabs, a resubmit after a slow answer) must not create two customers.
        $lock = Cache::lock('create-customer:'.$client->id, 120);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['customer' => __('A customer is already being created for this client.')]);
        }

        try {
            return $this->create($actor, $client, $data, $paymentTerms);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array{name: string, email: string|null, vat_zone_number: int|string, number_mode: string, customer_number: int|string|null}  $data
     *
     * @throws ValidationException
     */
    private function create(User $actor, SourceClient $client, array $data, int $paymentTerms): CustomerMapping
    {
        $agreement = EconomicAgreement::current();

        if (CustomerMapping::query()->where('source_client_id', $client->id)->where('economic_agreement_id', $agreement->id ?? 0)->whereNull('invalidated_at')->exists()) {
            throw ValidationException::withMessages(['customer' => __('This client was linked meanwhile. Relink it instead of creating a customer.')]);
        }

        $number = $data['number_mode'] === self::NUMBER_TYPED ? (int) $data['customer_number'] : null;

        try {
            $taken = $number !== null && $this->customers->find($number) instanceof CustomerData;
        } catch (EconomicException $exception) {
            throw ValidationException::withMessages(['customer' => __('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()])]);
        }

        if ($taken) {
            throw ValidationException::withMessages(['customer_number' => __('Customer :number already exists in e-conomic.', ['number' => $number])]);
        }

        $email = trim((string) ($data['email'] ?? ''));
        $new = new NewCustomerData(
            name: trim($data['name']),
            currency: $client->source->default_currency,
            customerGroupNumber: $this->settings->customer_group_number,
            paymentTermsNumber: $paymentTerms,
            vatZoneNumber: (int) $data['vat_zone_number'],
            customerNumber: $number,
            email: $email === '' ? null : $email,
            layoutNumber: $this->settings->default_layout_number,
        );

        try {
            $customer = $this->customers->create($new);
        } catch (EconomicValidationException $exception) {
            throw ValidationException::withMessages(['customer' => __('e-conomic refused the customer: :reason', ['reason' => implode(' ', $exception->messages())])]);
        } catch (EconomicException $exception) {
            throw ValidationException::withMessages(['customer' => __('e-conomic did not confirm the customer (:reason). Check in e-conomic whether it was created before trying again.', ['reason' => $exception->getMessage()])]);
        }

        Audit::record(AuditEvent::CustomerCreated, $client, [
            'customer_number' => $customer->customerNumber,
            'customer_name' => $customer->name,
            'vat_zone_number' => $new->vatZoneNumber,
        ], $actor);

        try {
            return $this->linkCustomer->handle($actor, $client, $customer->customerNumber, MatchMethod::AdminCreated, $customer);
        } catch (ValidationException) {
            // The customer exists now: say which, so nobody creates it a second time.
            throw ValidationException::withMessages(['customer' => __('Customer :number was created in e-conomic but could not be linked. Link it with that number.', ['number' => $customer->customerNumber])]);
        }
    }
}
