<?php

declare(strict_types=1);

namespace App\Livewire\Navigation;

use App\Support\Navigation\MainMenu;
use App\Support\Navigation\NavigateRequest;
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
    #[On('hire-updated')]
    public function refreshCount(): void {}

    public function render(): View
    {
        // A navigate response's sidebar is thrown away (the persisted one stays), and
        // page-changed fetches the real count right after, so don't count twice.
        $isNavigateRequest = NavigateRequest::is(request());

        return view('livewire.navigation.menu-badge', [
            'count' => $isNavigateRequest ? 0 : app(MainMenu::class)->badgeCount($this->route),
        ]);
    }
}
