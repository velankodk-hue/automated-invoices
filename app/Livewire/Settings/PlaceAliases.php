<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Actions\Geo\SavePlaceAlias;
use App\Actions\Geo\SetPlaceAliasActive;
use App\Enums\Permission;
use App\Livewire\Concerns\DispatchesToasts;
use App\Models\PlaceAlias;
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
 * Settings → Addresses → Aliases: place names (airports, cities, local spellings) that tell the
 * country when an address names none. "Delete" switches an alias off; switched-off aliases are
 * listed below and can be switched on again.
 */
final class PlaceAliases extends Component
{
    use DispatchesToasts;
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Url(as: 'alias_search', except: '')]
    public string $search = '';

    public bool $showEdit = false;

    #[Locked]
    public ?int $aliasId = null;

    public string $aliasName = '';

    public string $aliasCountry = '';

    public string $aliasNote = '';

    public function mount(): void
    {
        $this->authorize(Permission::SettingsManage->value);
    }

    public function updatedSearch(): void
    {
        $this->resetPage('aliases');
    }

    public function create(): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $this->resetErrorBag();
        $this->aliasId = null;
        $this->aliasName = '';
        $this->aliasCountry = '';
        $this->aliasNote = '';
        $this->showEdit = true;
    }

    public function edit(int $aliasId): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $alias = PlaceAlias::query()->findOrFail($aliasId);

        $this->resetErrorBag();
        $this->aliasId = $alias->id;
        $this->aliasName = $alias->alias_normalized;
        $this->aliasCountry = $alias->country_code;
        $this->aliasNote = $alias->note ?? '';
        $this->showEdit = true;
    }

    public function save(SavePlaceAlias $savePlaceAlias): void
    {
        $this->authorize(Permission::SettingsManage->value);
        $alias = $this->aliasId === null ? null : PlaceAlias::query()->findOrFail($this->aliasId);

        $count = $savePlaceAlias->handle($this->actor(), $alias, $this->aliasName, $this->aliasCountry, $this->aliasNote);

        $this->showEdit = false;
        $this->refreshLists();
        $this->toast($this->savedMessage(__('Alias saved.'), $count));
    }

    public function setActive(int $aliasId, bool $active, SetPlaceAliasActive $setPlaceAliasActive): void
    {
        $this->authorize(Permission::SettingsManage->value);

        $count = $setPlaceAliasActive->handle($this->actor(), PlaceAlias::query()->findOrFail($aliasId), $active);

        $this->refreshLists();
        $this->toast($this->savedMessage($active ? __('Alias switched on.') : __('Alias switched off.'), $count));
    }

    /**
     * @return LengthAwarePaginator<int, PlaceAlias>
     */
    #[Computed]
    public function aliases(): LengthAwarePaginator
    {
        $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($this->search));

        return PlaceAlias::query()
            ->where('is_active', true)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('alias_normalized', "%{$search}%")
                ->orWhere('country_code', strtoupper($search))
                ->orWhereLike('note', "%{$search}%")))
            ->orderBy('alias_normalized')
            ->paginate(self::PER_PAGE, pageName: 'aliases');
    }

    /**
     * Few by nature: an alias is switched off by hand.
     *
     * @return Collection<int, PlaceAlias>
     */
    #[Computed]
    public function inactive(): Collection
    {
        return PlaceAlias::query()->where('is_active', false)->orderBy('alias_normalized')->limit(200)->get();
    }

    public function paginationView(): string
    {
        return 'components.ui.pagination';
    }

    public function render(): View
    {
        return view('livewire.settings.place-aliases');
    }

    private function savedMessage(string $message, int $count): string
    {
        return $count === 0 ? $message : $message.' '.trans_choice(':count hire will be checked again.|:count hires will be checked again.', $count, ['count' => $count]);
    }

    private function refreshLists(): void
    {
        unset($this->aliases, $this->inactive);
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
