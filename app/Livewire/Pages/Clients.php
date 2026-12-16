<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Customers\LinkCustomer;
use App\Actions\Customers\LinkExactMatches;
use App\Actions\Customers\RequestCustomerLookup;
use App\Blockers\BlockerEngine;
use App\Enums\MatchMethod;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\EconomicAgreement;
use App\Models\Source;
use App\Models\SourceClient;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Clients (spec §3.5): every source client and its e-conomic customer on the current agreement,
 * in tabs Linked · Unlinked · Excluded, plus go-live matching (unlinked clients next to their
 * candidates). The selected client opens in the sheet (?client=<id>). e-conomic is asked only
 * by the person's actions; lookups run in the queue.
 *
 * @property-read LengthAwarePaginator<int, SourceClient> $clients
 * @property-read array{linked: int, unlinked: int, excluded: int} $counts
 * @property-read Collection<int, Source> $sources
 * @property-read array{done: int, total: int}|null $lookupProgress
 * @property-read EconomicAgreement|null $agreement
 * @property-read string|null $selectedName
 */
final class Clients extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 50;

    public const array TABS = ['linked', 'unlinked', 'excluded', 'go-live'];

    public const array FLAGS = ['adhoc', 'pays-by-link', 'none'];

    /** An active mapping of the row's client on the agreement bound to "?". */
    private const string ACTIVE_MAPPING_SQL = 'select 1 from customer_mappings where customer_mappings.source_client_id = source_clients.id and customer_mappings.economic_agreement_id = ? and customer_mappings.invalidated_at is null';

    #[Url]
    public string $tab = 'unlinked';

    /** Until when (Unix time) the list refreshes itself while queued exact links run. */
    #[Locked]
    public int $pollUntil = 0;

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'source', except: '')]
    public string $sourceFilter = '';

    #[Url(as: 'flag', except: '')]
    public string $flagFilter = '';

    #[Url(as: 'client', except: '')]
    public string $selectedClient = '';

    public bool $showSheet = false;

    /**
     * The route checks this too; repeating it keeps the component safe wherever it is mounted.
     */
    public function mount(): void
    {
        $this->authorize(Permission::CustomersLink->value);

        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'unlinked';
        $this->flagFilter = in_array($this->flagFilter, self::FLAGS, true) ? $this->flagFilter : '';

        if ($this->selectedClient !== '') {
            $this->openClient($this->selectedClient);
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'unlinked';
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'sourceFilter', 'flagFilter'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'sourceFilter', 'flagFilter');
        $this->resetPage();
    }

    public function openClient(int|string $id): void
    {
        $id = is_int($id) || ctype_digit($id) ? (int) $id : 0;

        if (! SourceClient::query()->whereKey($id)->exists()) {
            $this->closeSheet();

            return;
        }

        $this->selectedClient = (string) $id;
        $this->showSheet = true;
        unset($this->selectedName);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    #[On('client-linked')]
    #[On('client-updated')]
    public function refreshList(): void
    {
        unset($this->clients, $this->counts, $this->lookupProgress);
    }

    /** Go-live: links one client to a suggested customer. */
    public function linkCandidate(int $clientId, int $customerNumber, LinkCustomer $linkCustomer): void
    {
        $client = SourceClient::query()->find($clientId);

        if (! $client instanceof SourceClient) {
            return;
        }

        try {
            $mapping = $linkCustomer->handle($this->actor(), $client, $customerNumber, MatchMethod::AdminSelected);
        } catch (EconomicException $exception) {
            $this->toast(__('e-conomic could not be asked: :reason', ['reason' => $exception->getMessage()]), Tone::Danger);

            return;
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        $this->refreshList();
        $this->toast(__(':client linked to customer :number (:name).', ['client' => $client->name, 'number' => $mapping->economic_customer_number, 'name' => $mapping->economic_customer_name]));
    }

    public function linkAllExact(LinkExactMatches $linkExactMatches): void
    {
        try {
            $queued = $linkExactMatches->handle($this->actor());
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        // The list refreshes while the queued links run.
        $this->pollUntil = $queued > 0 ? now()->addMinutes(2)->getTimestamp() : 0;
        $this->toast(trans_choice(':count exact match is being linked. Each is checked with e-conomic first.|:count exact matches are being linked. Each is checked with e-conomic first.', $queued, ['count' => $queued]));
    }

    public function findAllCandidates(RequestCustomerLookup $requestCustomerLookup): void
    {
        try {
            $queued = $requestCustomerLookup->handle($this->actor());
        } catch (ValidationException $exception) {
            $this->toastRefusal($exception);

            return;
        }

        unset($this->lookupProgress);
        $this->toast(trans_choice(':count customer lookup queued.|:count customer lookups queued.', $queued, ['count' => $queued]));
    }

    /**
     * @return LengthAwarePaginator<int, SourceClient>
     */
    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        $agreementId = $this->agreement->id ?? 0;

        return $this->filtered()
            ->tap(fn (Builder $query) => $this->applyTab($query, $agreementId))
            ->with([
                'source:id,name',
                'customerMappings' => fn ($query) => $query->where('economic_agreement_id', $agreementId)->whereNull('invalidated_at'),
            ])
            ->withCount(['items as open_hires_count' => fn (Builder $items) => $items->whereIn('status', BlockerEngine::OPEN_STATUSES)])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Clients per tab, with the filters applied; one query.
     *
     * @return array{linked: int, unlinked: int, excluded: int}
     */
    #[Computed]
    public function counts(): array
    {
        $agreementId = $this->agreement->id ?? 0;
        $row = $this->filtered()
            ->toBase()
            ->selectRaw('sum(is_excluded = 1) as excluded')
            ->selectRaw('sum(is_excluded = 0 and exists ('.self::ACTIVE_MAPPING_SQL.')) as linked', [$agreementId])
            ->selectRaw('sum(is_excluded = 0 and not exists ('.self::ACTIVE_MAPPING_SQL.')) as unlinked', [$agreementId])
            ->first();

        return [
            'linked' => (int) ($row->linked ?? 0),
            'unlinked' => (int) ($row->unlinked ?? 0),
            'excluded' => (int) ($row->excluded ?? 0),
        ];
    }

    /**
     * @return Collection<int, Source>
     */
    #[Computed]
    public function sources(): Collection
    {
        return Source::query()->orderBy('name')->get(['id', 'key', 'name']);
    }

    /**
     * @return array{done: int, total: int}|null
     */
    #[Computed]
    public function lookupProgress(): ?array
    {
        return RequestCustomerLookup::progress();
    }

    #[Computed]
    public function agreement(): ?EconomicAgreement
    {
        return EconomicAgreement::current();
    }

    #[Computed]
    public function selectedName(): ?string
    {
        if (! ctype_digit($this->selectedClient)) {
            return null;
        }

        $name = SourceClient::query()->whereKey((int) $this->selectedClient)->value('name');

        return is_string($name) ? $name : null;
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.pages.clients', [
            'tabs' => [
                'linked' => __('Linked'),
                'unlinked' => __('Unlinked'),
                'excluded' => __('Excluded'),
                'go-live' => __('Go-live matching'),
            ],
        ])->title(__('Clients'));
    }

    /**
     * Search, source and flag filters (the tabs come on top).
     *
     * @return Builder<SourceClient>
     */
    private function filtered(): Builder
    {
        $search = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return SourceClient::query()
            ->when($this->sourceFilter !== '', fn (Builder $query) => $query->whereHas('source', fn (Builder $source) => $source->where('key', $this->sourceFilter)))
            ->when($this->flagFilter === 'adhoc', fn (Builder $query) => $query->where('is_adhoc', true))
            ->when($this->flagFilter === 'pays-by-link', fn (Builder $query) => $query->where('may_pay_by_link', true))
            ->when($this->flagFilter === 'none', fn (Builder $query) => $query->where('is_adhoc', false)->where('may_pay_by_link', false))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $where) => $where
                ->whereLike('name', $like)
                ->orWhereLike('external_code', $like)
                ->orWhereLike('external_code', mb_strtoupper($like))
                ->orWhereLike('email', $like)));
    }

    /**
     * @param  Builder<SourceClient>  $query
     */
    private function applyTab(Builder $query, int $agreementId): void
    {
        $active = static fn (Builder $mappings) => $mappings->where('economic_agreement_id', $agreementId)->whereNull('invalidated_at');

        match ($this->tab) {
            'linked' => $query->where('is_excluded', false)->whereHas('customerMappings', $active),
            'excluded' => $query->where('is_excluded', true),
            default => $query->where('is_excluded', false)->whereDoesntHave('customerMappings', $active),
        };
    }

    private function closeSheet(): void
    {
        $this->selectedClient = '';
        $this->showSheet = false;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
