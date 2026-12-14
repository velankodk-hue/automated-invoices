<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Livewire\Concerns\SetsAddressCountry;
use App\Models\BillableItem;
use App\Models\ItemLocation;
use App\Services\Geo\AffectedItems;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Settings → Addresses → Unresolved: every real address no rule could place, with how many
 * hires use it. Setting its country once resolves all of them again.
 */
final class UnresolvedAddresses extends Component
{
    use SetsAddressCountry;
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Url(as: 'unresolved_search', except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('manageAddressCountries');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('unresolved');
    }

    /**
     * @return LengthAwarePaginator<int, ItemLocation>
     */
    #[Computed]
    public function addresses(): LengthAwarePaginator
    {
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));

        return ItemLocation::query()
            ->where('is_placeholder', false)
            ->whereNull('country_code')
            // Only hires whose scope can still change: a drafted hire's address would never leave the list.
            ->whereIn('billable_item_id', BillableItem::query()->select('id')->whereIn('status', AffectedItems::RESOLVABLE_STATUSES))
            ->when($search !== '', fn (Builder $query) => $query->whereLike('address', "%{$search}%"))
            ->selectRaw('address_hash, min(address) as address, count(distinct billable_item_id) as hires')
            ->groupBy('address_hash')
            ->orderByDesc('hires')
            ->orderBy('address_hash')
            ->paginate(self::PER_PAGE, pageName: 'unresolved');
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.settings.unresolved-addresses');
    }

    protected function countryWasSet(): void
    {
        unset($this->addresses);
    }
}
