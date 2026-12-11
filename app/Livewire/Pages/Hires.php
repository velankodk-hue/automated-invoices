<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Enums\HireFilter;
use App\Enums\Permission;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

final class Hires extends Component
{
    /** A HireFilter value; kept as a string so a bad ?status= falls back instead of failing. */
    #[Url]
    public string $status = 'attention';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize(Permission::ItemsView->value);

        $this->status = $this->filter()->value;
    }

    public function setStatus(string $status): void
    {
        $this->status = (HireFilter::tryFrom($status) ?? HireFilter::default())->value;
    }

    public function render(): View
    {
        return view('livewire.pages.hires', [
            'filters' => HireFilter::cases(),
            'activeFilter' => $this->filter(),
        ])->title(__('Hires'));
    }

    private function filter(): HireFilter
    {
        return HireFilter::tryFrom($this->status) ?? HireFilter::default();
    }
}
