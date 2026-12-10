<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use Illuminate\Contracts\View\View;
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
        'logs' => 'Logs',
    ];

    #[Url]
    public string $tab = 'connection';

    public function mount(): void
    {
        $this->normaliseTab();
    }

    public function updatedTab(): void
    {
        $this->normaliseTab();
    }

    public function render(): View
    {
        return view('livewire.pages.settings')->title(__('Settings'));
    }

    private function normaliseTab(): void
    {
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'connection';
    }
}
