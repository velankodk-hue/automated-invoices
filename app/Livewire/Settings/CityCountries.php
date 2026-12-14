<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Geo\SaveCityCountry;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\CityCountry;
use App\Models\Source;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Settings → Addresses → Cities: each source's operating cities and their countries, the
 * fallback when none of a hire's addresses resolves.
 */
final class CityCountries extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 50;

    #[Url(as: 'city_source', except: '')]
    public string $sourceKey = '';

    #[Url(as: 'city_search', except: '')]
    public string $search = '';

    public bool $showEdit = false;

    #[Locked]
    public ?int $cityId = null;

    public string $cityName = '';

    public string $cityCountry = '';

    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->sourceKey = $this->sources()->contains('key', $this->sourceKey) ? $this->sourceKey : (string) $this->sources()->first()?->key;
    }

    public function updatedSourceKey(): void
    {
        $this->resetPage('cities');
    }

    public function updatedSearch(): void
    {
        $this->resetPage('cities');
    }

    public function create(): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->resetErrorBag();
        $this->cityId = null;
        $this->cityName = '';
        $this->cityCountry = '';
        $this->showEdit = true;
    }

    public function edit(int $cityId): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $city = CityCountry::query()->where('source_id', $this->source()->id)->findOrFail($cityId);

        $this->resetErrorBag();
        $this->cityId = $city->id;
        $this->cityName = $city->city_normalized;
        $this->cityCountry = $city->country_code;
        $this->showEdit = true;
    }

    public function save(SaveCityCountry $saveCityCountry): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $source = $this->source();
        $city = $this->cityId === null ? null : CityCountry::query()->where('source_id', $source->id)->findOrFail($this->cityId);

        $count = $saveCityCountry->handle($this->actor(), $source, $city, $this->cityName, $this->cityCountry);

        $this->showEdit = false;
        unset($this->cities);
        $this->toast($count === 0 ? __('City saved.') : __('City saved.').' '.trans_choice(':count hire will be checked again.|:count hires will be checked again.', $count, ['count' => $count]));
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
     * @return LengthAwarePaginator<int, CityCountry>
     */
    #[Computed]
    public function cities(): LengthAwarePaginator
    {
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));

        return CityCountry::query()
            ->where('source_id', $this->sources()->firstWhere('key', $this->sourceKey)->id ?? 0)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('city_normalized', "%{$search}%")
                ->orWhere('country_code', strtoupper($search))))
            ->orderBy('city_normalized')
            ->paginate(self::PER_PAGE, pageName: 'cities');
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.settings.city-countries');
    }

    private function source(): Source
    {
        $source = $this->sources()->firstWhere('key', $this->sourceKey);
        abort_unless($source instanceof Source, 404);

        return $source;
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
