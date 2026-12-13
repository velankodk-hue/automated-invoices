<?php

declare(strict_types=1);

namespace App\Livewire\Navigation;

use App\Support\Navigation\MainMenu;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The count on one sidebar item. The sidebar is persisted across wire:navigate, so its
 * HTML is never rendered again; this component re-renders only itself after each
 * navigation (resources/js/app.js dispatches page-changed).
 */
final class MenuBadge extends Component
{
    #[Locked]
    public string $route;

    /**
     * Listening is enough: Livewire renders the component again after the event.
     */
    #[On('page-changed')]
    public function refreshCount(): void {}

    public function render(): View
    {
        return view('livewire.navigation.menu-badge', [
            'count' => app(MainMenu::class)->badgeCount($this->route),
        ]);
    }
}
