<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\CountrySource;
use App\Enums\ItemStatus;
use App\Livewire\Concerns\SetsAddressCountry;
use App\Models\AddressCountryCache;
use App\Services\Geo\AffectedItems;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Settings → Addresses → Country cache: every address with a known country, how it was found
 * and by whom. A person can set or change the country; that choice always wins.
 */
final class AddressCountries extends Component
{
    use SetsAddressCountry;
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Url(as: 'country_search', except: '')]
    public string $search = '';

    #[Url(as: 'country_source', except: '')]
    public string $sourceFilter = '';

    #[Url(as: 'in_open_hires', except: false)]
    public bool $inOpenHires = false;

    public function mount(): void
    {
        $this->authorize('manageAddressCountries');
        $this->sourceFilter = CountrySource::tryFrom($this->sourceFilter) instanceof CountrySource ? $this->sourceFilter : '';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSourceFilter(): void
    {
        $this->resetPage();
    }

    public function updatedInOpenHires(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, AddressCountryCache>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(trim($this->search)));

        return AddressCountryCache::query()
            ->with('resolver:id,name')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('normalized_address', "%{$search}%")
                ->orWhere('country_code', strtoupper($search))))
            ->when(CountrySource::tryFrom($this->sourceFilter), fn (Builder $query, CountrySource $source) => $query->where('source', $source))
            ->when($this->inOpenHires, fn (Builder $query) => $query->whereExists(fn (QueryBuilder $exists) => $exists
                ->selectRaw('1')
                ->from('item_locations')
                ->join('billable_items', 'billable_items.id', '=', 'item_locations.billable_item_id')
                ->whereColumn('item_locations.address_hash', 'address_country_cache.address_hash')
                ->whereIn('billable_items.status', array_map(static fn (ItemStatus $status): string => $status->value, AffectedItems::OPEN_STATUSES))))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: 'countries');
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.settings.address-countries', [
            'sources' => collect(CountrySource::cases())
                ->reject(static fn (CountrySource $source): bool => in_array($source, [CountrySource::Geocoder, CountrySource::CityFallback], true))
                ->mapWithKeys(static fn (CountrySource $source): array => [$source->value => $source->label()])
                ->all(),
        ]);
    }

    protected function countryWasSet(): void
    {
        unset($this->entries);
    }
}
