<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * One sidebar entry. The label is a translation key; the badge closure returns
 * a count of items that need attention (hidden when 0). The ability is the Gate
 * check (usually a Permission value) the route also enforces; null means any user.
 */
final readonly class MenuItem
{
    /**
     * @param  (Closure(): int)|null  $badge
     */
    public function __construct(
        public string $route,
        public string $label,
        public string $icon,
        public ?Closure $badge = null,
        public ?string $ability = null,
    ) {}

    public function isVisible(): bool
    {
        return $this->ability === null || Gate::allows($this->ability);
    }

    public function url(): string
    {
        return route($this->route);
    }

    public function isActive(): bool
    {
        return Route::currentRouteNamed($this->route, $this->route.'.*');
    }

    public function badgeCount(): int
    {
        return $this->badge instanceof Closure ? ($this->badge)() : 0;
    }
}
