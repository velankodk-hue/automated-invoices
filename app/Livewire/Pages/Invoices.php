<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Enums\Permission;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Invoices extends Component
{
    /**
     * The route checks this too; repeating it keeps the component safe wherever it is mounted.
     */
    public function mount(): void
    {
        $this->authorize(Permission::InvoicesView->value);
    }

    public function render(): View
    {
        return view('livewire.pages.invoices')->title(__('Invoices'));
    }
}
