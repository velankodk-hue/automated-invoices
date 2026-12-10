<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Clients extends Component
{
    public function render(): View
    {
        return view('livewire.pages.clients')->title(__('Clients'));
    }
}
