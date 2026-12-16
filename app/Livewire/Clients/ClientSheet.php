<?php

declare(strict_types=1);

namespace App\Livewire\Clients;

use App\Actions\Clients\UpdateSourceClientFlags;
use App\Actions\Customers\RequestCustomerLookup;
use App\Actions\Customers\UnlinkCustomer;
use App\Blockers\BlockerEngine;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\SourceClient;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

/**
 * One client in the bottom sheet (spec §3.5): details, the link on the current agreement and
 * every mapping before it, flags as switches, Link / Relink / Unlink / Create, the lookup's
 * candidates and the client's open hires. Changes go through Actions; the list is told.
 *
 * @property-read SourceClient $client
 * @property-read CustomerMapping|null $mapping
 * @property-read Collection<int, CustomerMapping> $mappings
 * @property-read Collection<int, BillableItem> $openHires
 * @property-read Collection<int, Activity> $activity
 */
final class ClientSheet extends Component
{
    use DispatchesToasts;

    public const int OPEN_HIRES_SHOWN = 20;

    #[Locked]
    public int $clientId;

    public bool $showUnlink = false;

    public string $unlinkReason = '';

    public bool $showExcludeClient = false;

    /** Every request: a role can lose the permission while the sheet is open. */
    public function boot(): void
    {
        $this->authorize(Permission::CustomersLink->value);
    }

    public function mount(int $clientId): void
    {
        $this->clientId = $clientId;
    }

    #[Computed]
    public function client(): SourceClient
    {
        return SourceClient::query()->with('source:id,name,default_currency')->findOrFail($this->clientId);
    }

    #[Computed]
    public function mapping(): ?CustomerMapping
    {
        $agreement = EconomicAgreement::current();

        return $agreement instanceof EconomicAgreement ? $this->mappings->first(static fn (CustomerMapping $mapping): bool => $mapping->economic_agreement_id === $agreement->id && $mapping->invalidated_at === null) : null;
    }

    /**
     * Every mapping of the client, on every agreement, newest first.
     *
     * @return Collection<int, CustomerMapping>
     */
    #[Computed]
    public function mappings(): Collection
    {
        return CustomerMapping::query()
            ->with(['linker:id,name', 'economicAgreement:id,name,agreement_number'])
            ->where('source_client_id', $this->clientId)
            ->orderByDesc('linked_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, BillableItem>
     */
    #[Computed]
    public function openHires(): Collection
    {
        return BillableItem::query()
            ->where('source_client_id', $this->clientId)
            ->whereIn('status', BlockerEngine::OPEN_STATUSES)
            ->orderByDesc('service_started_at')
            ->limit(self::OPEN_HIRES_SHOWN)
            ->get(['id', 'ulid', 'external_ref', 'status', 'service_started_at', 'amount_minor', 'currency', 'open_blocker_count']);
    }

    /**
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function activity(): Collection
    {
        return Activity::query()
            ->with('causer')
            ->where('subject_type', $this->client->getMorphClass())
            ->where('subject_id', $this->clientId)
            ->latest('id')
            ->limit(30)
            ->get();
    }

    public function openHiresCount(): int
    {
        return BillableItem::query()->where('source_client_id', $this->clientId)->whereIn('status', BlockerEngine::OPEN_STATUSES)->count();
    }

    public function searchAgain(RequestCustomerLookup $requestCustomerLookup): void
    {
        try {
            $queued = $requestCustomerLookup->handle($this->actor(), $this->client);
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        $this->toast($queued > 0 ? __('Customer lookup queued. Suggestions appear when it is done.') : __('This client needs no lookup.'));
    }

    public function openUnlink(): void
    {
        $this->resetValidation();
        $this->unlinkReason = '';
        $this->showUnlink = $this->mapping instanceof CustomerMapping;
    }

    public function unlink(UnlinkCustomer $unlinkCustomer): void
    {
        $unlinkCustomer->handle($this->actor(), $this->client, $this->unlinkReason);
        $this->showUnlink = false;
        $this->changed(__('Client unlinked. Its open hires are checked again.'));
    }

    /** A flag switched; excluding the client asks first. */
    public function setFlag(string $flag, bool $value, UpdateSourceClientFlags $updateFlags): void
    {
        if (! in_array($flag, UpdateSourceClientFlags::FLAGS, true)) {
            return;
        }

        if ($flag === 'is_excluded' && $value) {
            $this->authorize(Permission::ItemsExclude->value);
            $this->showExcludeClient = true;

            return;
        }

        $updateFlags->handle($this->actor(), $this->client, [$flag => $value]);
        $this->changed(__('Client updated.'));
    }

    public function confirmExcludeClient(UpdateSourceClientFlags $updateFlags): void
    {
        $updateFlags->handle($this->actor(), $this->client, ['is_excluded' => true]);
        $this->showExcludeClient = false;
        $this->changed(__('Client excluded. Its open hires are excluded too.'));
    }

    #[On('client-linked')]
    public function clientLinked(int $clientId): void
    {
        if ($clientId === $this->clientId) {
            $this->forget();
        }
    }

    public function render(): View
    {
        return view('livewire.clients.client-sheet');
    }

    private function changed(string $message): void
    {
        $this->forget();
        $this->dispatch('client-updated');
        $this->toast($message);
    }

    private function forget(): void
    {
        unset($this->client, $this->mapping, $this->mappings, $this->openHires, $this->activity);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
