<?php

declare(strict_types=1);

namespace App\Livewire\Settings;

use App\Enums\Permission;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Settings → Addresses: how addresses get their country. The country cache and the unresolved
 * list are open to anyone who may resolve product blockers; aliases, cities and postcodes need
 * settings.manage.
 */
final class Addresses extends Component
{
    /** Sub-tab key => label translation key. */
    public const array SECTIONS = [
        'countries' => 'Country cache',
        'unresolved' => 'Unresolved',
        'aliases' => 'Aliases',
        'cities' => 'Cities',
        'postcodes' => 'Postcodes',
    ];

    /** Sections that need settings.manage. */
    private const array ADMIN_SECTIONS = ['aliases', 'cities', 'postcodes'];

    #[Url(as: 'addresses', except: 'countries')]
    public string $section = 'countries';

    public function mount(): void
    {
        $this->authorize('manageAddressCountries');
        $this->normalise();
    }

    public function updatedSection(): void
    {
        $this->normalise();
    }

    /**
     * @return array<string, string>
     */
    public function sections(): array
    {
        $isAdmin = Gate::allows(Permission::SettingsManage->value);

        return array_filter(
            self::SECTIONS,
            static fn (string $key): bool => $isAdmin || ! in_array($key, self::ADMIN_SECTIONS, true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function render(): View
    {
        return view('livewire.settings.addresses', ['sections' => $this->sections()]);
    }

    private function normalise(): void
    {
        $this->section = array_key_exists($this->section, $this->sections()) ? $this->section : 'countries';
    }
}
