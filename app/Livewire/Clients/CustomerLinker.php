<?php

declare(strict_types=1);

namespace App\Livewire\Clients;

use App\Actions\Customers\CreateEconomicCustomer;
use App\Actions\Customers\LinkCustomer;
use App\Actions\Customers\SearchCustomers;
use App\Enums\MatchMethod;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\SourceClient;
use App\Models\User;
use App\Services\Economic\Data\CustomerData;
use App\Services\Economic\EconomicReferenceData;
use App\Services\Economic\Exceptions\EconomicException;
use App\Settings\InvoicingSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The Link and Create customer modals, mounted once per page and opened by the
 * "link-customer" / "create-customer" events from the hire sheet, the client sheet and go-live
 * matching. e-conomic is asked only when the person acts (search, link, create, opening Create
 * for the VAT zones), never while rendering. Success dispatches "client-linked".
 *
 * @property-read SourceClient|null $client
 */
final class CustomerLinker extends Component
{
    use DispatchesToasts;

    #[Locked]
    public ?int $clientId = null;

    public bool $showLink = false;

    public bool $showCreate = false;

    public string $search = '';

    /** @var list<array{number: int, name: string, email: string|null, barred: bool}> */
    #[Locked]
    public array $results = [];

    public bool $searched = false;

    public string $name = '';

    public string $email = '';

    public string $vatZone = '';

    public string $numberMode = CreateEconomicCustomer::NUMBER_ASSIGN;

    public string $customerNumber = '';

    /** @var array<int, string> VAT zone number => label, read when Create opens */
    #[Locked]
    public array $vatZones = [];

    #[On('link-customer')]
    public function openLink(int $clientId): void
    {
        $this->authorize(Permission::CustomersLink->value);
        $this->resetValidation();
        $this->clientId = SourceClient::query()->whereKey($clientId)->value('id');
        $this->reset('search', 'results', 'searched');
        $this->showLink = $this->clientId !== null;
    }

    public function searchCustomers(SearchCustomers $searchCustomers): void
    {
        $this->resetValidation();
        $this->validate(['search' => ['required', 'string', 'max:255']], ['search.required' => __('Enter a customer number, name or email.')]);

        try {
            $this->results = array_map(static fn (CustomerData $customer): array => [
                'number' => $customer->customerNumber,
                'name' => $customer->name,
                'email' => $customer->email,
                'barred' => $customer->barred,
            ], $searchCustomers->handle($this->actor(), $this->search));
        } catch (EconomicException $exception) {
            $this->results = [];
            $this->addError('search', __('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()]));
        }

        $this->searched = true;
    }

    public function link(int $customerNumber, LinkCustomer $linkCustomer): void
    {
        $client = $this->client;

        if (! $client instanceof SourceClient) {
            $this->showLink = false;

            return;
        }

        try {
            $mapping = $linkCustomer->handle($this->actor(), $client, $customerNumber, MatchMethod::AdminSelected);
        } catch (EconomicException $exception) {
            $this->addError('customer', __('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()]));

            return;
        }

        $this->showLink = false;
        $this->linked($client, __(':client linked to customer :number (:name).', ['client' => $client->name, 'number' => $mapping->economic_customer_number, 'name' => $mapping->economic_customer_name]));
    }

    #[On('create-customer')]
    public function openCreate(int $clientId, EconomicReferenceData $referenceData, InvoicingSettings $settings): void
    {
        $this->authorize(Permission::CustomersCreate->value);
        $this->resetValidation();
        $client = SourceClient::query()->find($clientId);

        if (! $client instanceof SourceClient) {
            return;
        }

        $this->clientId = $client->id;
        $this->name = $client->name;
        $this->email = $client->email ?? '';
        $this->numberMode = CreateEconomicCustomer::NUMBER_ASSIGN;
        $this->customerNumber = '';
        $this->vatZone = (string) ($settings->default_vat_zone_number ?? '');

        try {
            $this->vatZones = [];

            foreach ($referenceData->vatZones() as $zone) {
                $this->vatZones[$zone->number] = $zone->number.' · '.$zone->name;
            }
        } catch (EconomicException $exception) {
            $this->addError('customer', __('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()]));
        }

        $this->showLink = false;
        $this->showCreate = true;
    }

    public function create(CreateEconomicCustomer $createCustomer): void
    {
        $client = $this->client;

        if (! $client instanceof SourceClient) {
            $this->showCreate = false;

            return;
        }

        $this->resetValidation();
        $mapping = $createCustomer->handle($this->actor(), $client, [
            'name' => $this->name,
            'email' => $this->email,
            'vat_zone_number' => $this->vatZone,
            'number_mode' => $this->numberMode,
            'customer_number' => $this->numberMode === CreateEconomicCustomer::NUMBER_TYPED ? $this->customerNumber : null,
        ]);

        $this->showCreate = false;
        $this->linked($client, __('Customer :number (:name) created in e-conomic and linked.', ['number' => $mapping->economic_customer_number, 'name' => $mapping->economic_customer_name]));
    }

    #[Computed]
    public function client(): ?SourceClient
    {
        return $this->clientId === null ? null : SourceClient::query()->with('source:id,name,default_currency')->find($this->clientId);
    }

    /** The phase 4 rule the accountant confirms for production. */
    public function vatZoneHint(): string
    {
        return __('EU client: EU. Outside the EU: Abroad. Danish client: Domestic.');
    }

    public function render(): View
    {
        return view('livewire.clients.customer-linker');
    }

    private function linked(SourceClient $client, string $message): void
    {
        unset($this->client);
        $this->dispatch('client-linked', clientId: $client->id);
        $this->toast($message);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
