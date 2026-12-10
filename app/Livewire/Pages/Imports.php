<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Imports extends Component
{
    public function render(): View
    {
        return view('livewire.pages.imports')->title(__('Imports'));
    }
}
