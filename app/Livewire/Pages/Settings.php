<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Enums\Permission;
use App\Livewire\Settings\InvoicingDefaults;
use App\Services\Economic\EconomicReferenceData;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Settings extends Component
{
    /** Tab key => label translation key. */
    public const array TABS = [
        'connection' => 'e-conomic connection',
        'invoicing' => 'Invoicing defaults',
        'sources' => 'Sources',
        'addresses' => 'Addresses',
        'users' => 'Users & roles',
        'retention' => 'Data retention',
        'logs' => 'Logs',
    ];

    /** Sub-tabs of Users & roles: key => label translation key. */
    public const array USER_SECTIONS = [
        'users' => 'Users',
        'roles' => 'Roles',
        'security' => 'Security',
    ];

    /** Sub-tabs of Logs: key => label translation key. */
    public const array LOG_SECTIONS = [
        'api' => 'API calls',
        'activity' => 'Activity',
    ];

    #[Url]
    public string $tab = 'connection';

    #[Url(except: 'users')]
    public string $section = 'users';

    #[Url(as: 'logs', except: 'api')]
    public string $logSection = 'api';

    public function mount(): void
    {
        $this->authorize('viewSettings');
        $this->normalise();
    }

    public function updatedTab(): void
    {
        $this->normalise();
    }

    public function updatedSection(): void
    {
        $this->normalise();
    }

    public function updatedLogSection(): void
    {
        $this->normalise();
    }

    /**
     * The tabs this user may open, in display order.
     *
     * @return array<string, string>
     */
    public function tabs(): array
    {
        return array_filter(
            self::TABS,
            fn (string $key): bool => Gate::allows($this->abilityFor($key)),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * The Users & roles sub-tabs this user may open: Security is for super admins.
     *
     * @return array<string, string>
     */
    public function sections(): array
    {
        return array_filter(
            self::USER_SECTIONS,
            fn (string $key): bool => $key !== 'security' || Gate::allows('manageSecuritySettings'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function render(EconomicReferenceData $referenceData): View
    {
        return view('livewire.pages.settings', [
            'tabs' => $this->tabs(),
            'sections' => $this->sections(),
            'logSections' => self::LOG_SECTIONS,
            // Invoicing defaults renders at once from cached lists, else loads them after the page.
            'deferInvoicing' => $this->tab === 'invoicing' && ! $referenceData->isCached(InvoicingDefaults::REFERENCE_LISTS),
        ])->title(__('Settings'));
    }

    private function abilityFor(string $tab): string
    {
        return match ($tab) {
            'users' => Permission::UsersManage->value,
            'sources' => Permission::SourcesManage->value,
            'addresses' => 'manageAddressCountries',
            default => Permission::SettingsManage->value,
        };
    }

    private function normalise(): void
    {
        $tabs = $this->tabs();
        $this->tab = array_key_exists($this->tab, $tabs) ? $this->tab : (string) array_key_first($tabs);
        $this->section = array_key_exists($this->section, $this->sections()) ? $this->section : 'users';
        $this->logSection = array_key_exists($this->logSection, self::LOG_SECTIONS) ? $this->logSection : 'api';
    }
}
