<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Actions\Invoicing\CreateDraftsNow;
use App\Actions\Invoicing\RetryInvoices;
use App\Actions\Items\ExcludeItem;
use App\Actions\Items\RecheckItems;
use App\Blockers\BlockerEngine;
use App\Enums\BlockerType;
use App\Enums\HireFilter;
use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Enums\Tone;
use App\Enums\TripScope;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\BillableItem;
use App\Models\ItemBlocker;
use App\Models\Source;
use App\Models\SourceClient;
use App\Models\User;
use App\Settings\InvoicingSettings;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Hires: every imported hire with its blockers (spec §3.2). Status pills and blocker cards
 * filter the list; counts come from grouped queries. The selected hire opens in the sheet
 * (?hire=<ulid>), a child component that tells this list when it changed something.
 *
 * @property-read LengthAwarePaginator<int, BillableItem> $hires
 * @property-read string|null $selectedRef
 */
final class Hires extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 50;

    /** The four cards always shown, even at 0; other types appear only while they block something. */
    public const array CARDS = [BlockerType::CustomerNotLinked, BlockerType::MerchantChargeUnanswered, BlockerType::AmountInvalid, BlockerType::TripScopeUnresolved];

    /** A HireFilter value; kept as a string so a bad ?status= falls back instead of failing. */
    #[Url]
    public string $status = 'attention';

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'source', except: '')]
    public string $sourceFilter = '';

    #[Url(as: 'client', except: '')]
    public string $clientFilter = '';

    #[Url(as: 'blocker', except: '')]
    public string $blockerFilter = '';

    #[Url(as: 'scope', except: '')]
    public string $scopeFilter = '';

    #[Url(as: 'from', except: '')]
    public string $pickupFrom = '';

    #[Url(as: 'to', except: '')]
    public string $pickupTo = '';

    #[Url(as: 'sort', except: 'pickup')]
    public string $sort = 'pickup';

    #[Url(as: 'dir', except: 'desc')]
    public string $direction = 'desc';

    #[Url(as: 'hire', except: '')]
    public string $selectedHire = '';

    public bool $showSheet = false;

    /** @var array<int, mixed> ulids of the ticked rows, as the browser sent them (checked in selectedIds) */
    public array $selected = [];

    public bool $selectAll = false;

    public bool $showBulkExclude = false;

    public string $bulkExcludeReason = '';

    public function mount(): void
    {
        $this->authorize(Permission::ItemsView->value);

        $this->status = $this->filter()->value;
        $this->blockerFilter = BlockerType::tryFrom($this->blockerFilter) instanceof BlockerType ? $this->blockerFilter : '';
        $this->scopeFilter = TripScope::tryFrom($this->scopeFilter) instanceof TripScope ? $this->scopeFilter : '';
        $this->sort = in_array($this->sort, ['pickup', 'amount'], true) ? $this->sort : 'pickup';
        $this->direction = $this->direction === 'asc' ? 'asc' : 'desc';

        if ($this->selectedHire !== '') {
            $this->openHire($this->selectedHire);
        }
    }

    public function setStatus(string $status): void
    {
        $this->status = (HireFilter::tryFrom($status) ?? HireFilter::default())->value;
        $this->resetList();
    }

    public function filterByBlocker(string $type): void
    {
        $this->blockerFilter = $this->blockerFilter === $type || ! BlockerType::tryFrom($type) instanceof BlockerType ? '' : $type;
        $this->status = $this->blockerFilter === '' ? $this->status : HireFilter::NeedsAttention->value;
        $this->resetList();
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, ['pickup', 'amount'], true)) {
            return;
        }

        $this->direction = $this->sort === $column && $this->direction === 'desc' ? 'asc' : 'desc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'sourceFilter', 'clientFilter', 'blockerFilter', 'scopeFilter', 'pickupFrom', 'pickupTo');
        $this->resetList();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'sourceFilter', 'clientFilter', 'blockerFilter', 'scopeFilter', 'pickupFrom', 'pickupTo'], true)) {
            $this->resetList();
        }
    }

    /** Ticks or clears every row on this page. */
    public function updatedSelectAll(bool $all): void
    {
        $this->selected = $all ? array_values(array_map(static fn (BillableItem $item): string => $item->ulid, $this->hires->items())) : [];
    }

    public function openHire(string $ulid): void
    {
        $ulid = BillableItem::normalizeUlid($ulid);

        if (! BillableItem::query()->where('ulid', $ulid)->exists()) {
            $this->closeSheet();

            return;
        }

        $this->selectedHire = $ulid;
        $this->showSheet = true;
        unset($this->selectedRef);
    }

    public function updatedShowSheet(bool $open): void
    {
        if (! $open) {
            $this->closeSheet();
        }
    }

    /** The sheet changed the hire: counts, cards and the row may differ now. */
    #[On('hire-updated')]
    #[On('client-linked')]
    public function refreshList(): void
    {
        unset($this->hires, $this->statusCounts, $this->blockerCounts);
    }

    public function recheckSelected(RecheckItems $recheckItems): void
    {
        $ids = $this->selectedIds();

        if ($ids === []) {
            return;
        }

        $now = $recheckItems->handle($this->actor(), $ids);
        $this->selected = [];
        $this->refreshList();
        $this->toast($now
            ? trans_choice(':count hire checked again.|:count hires checked again.', count($ids), ['count' => count($ids)])
            : trans_choice(':count hire queued to be checked again.|:count hires queued to be checked again.', count($ids), ['count' => count($ids)]));
    }

    /** Retry for the selected hires that failed or were rejected by e-conomic. */
    public function retrySelected(RetryInvoices $retryInvoices): void
    {
        $this->authorize(Permission::InvoicesRetry->value);
        $ids = $this->selectedIds();

        if ($ids === []) {
            return;
        }

        $queued = $retryInvoices->handle($this->actor(), $ids);
        $this->selected = [];
        $this->refreshList();
        $this->toast(trans_choice(':count hire queued for a new draft.|:count hires queued for a new draft.', count($queued), ['count' => count($queued)]));
    }

    /** "Create drafts now" for the selected queued hires, or every queued hire. */
    public function createDrafts(CreateDraftsNow $createDraftsNow, bool $all = false): void
    {
        $this->authorize(Permission::InvoicesRetry->value);
        $count = $createDraftsNow->handle($this->actor(), $all ? null : $this->selectedIds());
        $this->selected = [];
        $this->refreshList();
        $this->toast(trans_choice(':count draft is being created.|:count drafts are being created.', $count, ['count' => $count]));
    }

    /** The safety switch is off: queued hires wait for a person. */
    #[Computed]
    public function draftsPaused(): bool
    {
        return ! app(InvoicingSettings::class)->auto_create_drafts;
    }

    public function openBulkExclude(): void
    {
        $this->authorize(Permission::ItemsExclude->value);
        $this->resetValidation();
        $this->bulkExcludeReason = '';
        $this->showBulkExclude = $this->selected !== [];
    }

    public function excludeSelected(ExcludeItem $excludeItem): void
    {
        $this->authorize(Permission::ItemsExclude->value);

        $this->validate(
            ['bulkExcludeReason' => ['required', 'string', 'max:500']],
            ['bulkExcludeReason.required' => __('Enter why these hires are excluded.')],
        );

        $excluded = 0;
        $skipped = 0;

        foreach (BillableItem::query()->whereIn('id', $this->selectedIds())->get() as $item) {
            if (! $item->status->canTransitionTo(ItemStatus::Excluded)) {
                $skipped++;

                continue;
            }

            try {
                $excludeItem->handle($this->actor(), $item, $this->bulkExcludeReason);
                $excluded++;
            } catch (ValidationException) {
                // Its status changed meanwhile (a draft started): leave it, count it.
                $skipped++;
            }
        }

        $this->showBulkExclude = false;
        $this->selected = [];
        $this->refreshList();
        $this->toast(
            trans_choice(':count hire excluded.|:count hires excluded.', $excluded, ['count' => $excluded])
            .($skipped > 0 ? ' '.trans_choice(':count could not be excluded (draft created or already excluded).|:count could not be excluded (draft created or already excluded).', $skipped, ['count' => $skipped]) : ''),
            $skipped > 0 ? Tone::Attention : Tone::Done,
        );
    }

    /**
     * @return LengthAwarePaginator<int, BillableItem>
     */
    #[Computed]
    public function hires(): LengthAwarePaginator
    {
        return $this->filtered()
            ->when($this->filter()->status(), fn (Builder $query, ItemStatus $status) => $query->where('status', $status))
            ->when($this->filter() === HireFilter::ChangedAfterDraft, fn (Builder $query) => $query->whereNotNull('changed_after_draft_at'))
            ->with([
                'source:id,name',
                'sourceClient:id,name,external_code',
                'locations' => fn ($query) => $query->select(['id', 'billable_item_id', 'sequence', 'address', 'is_placeholder', 'country_code'])->orderBy('sequence'),
                'openBlockers' => fn ($query) => $query->select(['id', 'billable_item_id', 'type', 'kind']),
            ])
            ->orderBy($this->sort === 'amount' ? 'amount_minor' : 'service_started_at', $this->sortDirection())
            ->orderBy('id', $this->sortDirection())
            ->paginate(self::PER_PAGE);
    }

    /** The open hire's ref, for the sheet's title. */
    #[Computed]
    public function selectedRef(): ?string
    {
        if ($this->selectedHire === '') {
            return null;
        }

        $ref = BillableItem::query()->where('ulid', $this->selectedHire)->value('external_ref');

        return is_string($ref) ? $ref : null;
    }

    /**
     * Hires per pill, with the other filters applied; one grouped query.
     *
     * @return array<string, int> HireFilter value => count
     */
    #[Computed]
    public function statusCounts(): array
    {
        $rows = $this->filtered()
            ->toBase()
            ->selectRaw('status, count(*) as hires, sum(changed_after_draft_at is not null) as changed')
            ->groupBy('status')
            ->get();

        $counts = array_fill_keys(array_map(static fn (HireFilter $filter): string => $filter->value, HireFilter::cases()), 0);

        foreach ($rows as $row) {
            $counts[HireFilter::All->value] += (int) $row->hires;
            $counts[HireFilter::ChangedAfterDraft->value] += (int) $row->changed;

            foreach (HireFilter::cases() as $filter) {
                if ($filter->status()?->value === $row->status) {
                    $counts[$filter->value] += (int) $row->hires;
                }
            }
        }

        return $counts;
    }

    /**
     * Open blockers per type, counted in hires that are still open; one grouped query.
     *
     * @return array<string, int> BlockerType value => hires
     */
    #[Computed]
    public function blockerCounts(): array
    {
        return ItemBlocker::query()
            ->toBase()
            ->whereNull('resolved_at')
            ->whereIn('billable_item_id', BillableItem::query()->select('id')->whereIn('status', BlockerEngine::OPEN_STATUSES))
            ->selectRaw('type, count(distinct billable_item_id) as hires')
            ->groupBy('type')
            ->pluck('hires', 'type')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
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
     * Clients with hires, for the client filter.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function clients(): array
    {
        return SourceClient::query()
            ->whereHas('items')
            ->orderBy('name')
            ->get(['id', 'name', 'external_code'])
            ->mapWithKeys(static fn (SourceClient $client): array => [$client->id => $client->name.' ('.$client->external_code.')'])
            ->all();
    }

    public static function scopeChip(TripScope $scope): string
    {
        return match ($scope) {
            TripScope::Domestic => 'dk',
            TripScope::International => 'intl',
            TripScope::Unresolved => 'unknown',
        };
    }

    public static function statusTone(ItemStatus $status): Tone
    {
        return match ($status) {
            ItemStatus::Blocked => Tone::Attention,
            ItemStatus::Failed => Tone::Danger,
            ItemStatus::Queued, ItemStatus::CreatingDraft => Tone::Queued,
            ItemStatus::DraftCreated => Tone::Done,
            ItemStatus::Received, ItemStatus::Excluded => Tone::Neutral,
        };
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.pages.hires', [
            'filters' => HireFilter::cases(),
            'activeFilter' => $this->filter(),
        ])->title(__('Hires'));
    }

    /**
     * Every filter except the status pill, so the pills count within the other filters.
     *
     * @return Builder<BillableItem>
     */
    private function filtered(): Builder
    {
        $search = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        // Refs are stored upper-case in a case-sensitive column; client names compare without case.
        $refLike = mb_strtoupper($like);

        return BillableItem::query()
            ->when($this->sourceFilter !== '', fn (Builder $query) => $query->whereHas('source', fn (Builder $source) => $source->where('key', $this->sourceFilter)))
            ->when(ctype_digit($this->clientFilter), fn (Builder $query) => $query->where('source_client_id', (int) $this->clientFilter))
            ->when(TripScope::tryFrom($this->scopeFilter), fn (Builder $query, TripScope $scope) => $query->where('trip_scope', $scope))
            ->when(BlockerType::tryFrom($this->blockerFilter), fn (Builder $query, BlockerType $type) => $query->whereHas('openBlockers', fn (Builder $blockers) => $blockers->where('type', $type)))
            ->when($this->isDate($this->pickupFrom), fn (Builder $query) => $query->where('service_started_at', '>=', $this->localDayStart($this->pickupFrom)))
            ->when($this->isDate($this->pickupTo), fn (Builder $query) => $query->where('service_started_at', '<', $this->localDayStart($this->pickupTo)->addDay()))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $where) => $where
                ->whereLike('external_ref', $refLike)
                ->orWhereLike('booking_ref', $like)
                ->orWhereLike('booking_ref', $refLike)
                ->orWhereHas('sourceClient', fn (Builder $client) => $client->whereLike('name', $like)->orWhereLike('external_code', $like))));
    }

    private function localDayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, Format::displayTimezone())->startOfDay()->utc();
    }

    private function isDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    /**
     * @return list<int>
     */
    private function selectedIds(): array
    {
        // The ticked rows come from the browser: anything but a string is ignored.
        $ulids = array_values(array_unique(array_map(BillableItem::normalizeUlid(...), array_filter($this->selected, is_string(...)))));

        return $ulids === [] ? [] : array_values(array_map(intval(...), BillableItem::query()->whereIn('ulid', $ulids)->pluck('id')->all()));
    }

    /** @return 'asc'|'desc' */
    private function sortDirection(): string
    {
        return $this->direction === 'asc' ? 'asc' : 'desc';
    }

    private function resetList(): void
    {
        $this->selected = [];
        $this->selectAll = false;
        $this->resetPage();
    }

    private function closeSheet(): void
    {
        $this->selectedHire = '';
        $this->showSheet = false;
    }

    private function filter(): HireFilter
    {
        return HireFilter::tryFrom($this->status) ?? HireFilter::default();
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
