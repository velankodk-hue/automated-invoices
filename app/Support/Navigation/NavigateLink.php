<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;

/**
 * Decides whether a link opens with wire:navigate (an in-place page swap).
 *
 * Only full-page Livewire routes (Route::livewire) are swapped. Everything else loads
 * normally: the guest pages (login, two-factor challenge, password reset, invitation),
 * logout and other session forms, downloads, Horizon, redirects and other hosts. They
 * are all plain controllers or live elsewhere, so the rule needs no exclusion list.
 */
#[Scoped]
final class NavigateLink
{
    /** @var array<string, bool> */
    private array $resolved = [];

    /** @var Collection<int, Route>|null */
    private ?Collection $getRoutesCache = null;

    public function __construct(
        private readonly Router $router,
        private readonly Request $request,
    ) {}

    /**
     * @param  bool|null  $navigate  explicit choice from the component's navigate prop; null decides from the href
     */
    public function shouldNavigate(?string $href, ?bool $navigate = null): bool
    {
        if ($href === null || $href === '' || str_starts_with($href, '#')) {
            return false;
        }

        return $navigate ?? ($this->resolved[$href] ??= $this->targetsLivewirePage($href));
    }

    private function targetsLivewirePage(string $href): bool
    {
        $parts = parse_url($href);

        if ($parts === false || ! $this->isOwnOrigin($parts)) {
            return false;
        }

        $probe = Request::create($href);

        // RouteCollection::match() would bind() the matched Route, overwriting the parameters
        // of the route being rendered when a page links to itself; matches() only tests.
        $route = $this->getRoutes()->first(fn (Route $route): bool => $route->matches($probe));

        return $route instanceof Route && $route->getAction('livewire_component') !== null;
    }

    /**
     * The GET routes, fallback last, built once: with route:cache every get() call
     * rebuilds all Route objects.
     *
     * @return Collection<int, Route>
     */
    private function getRoutes(): Collection
    {
        return $this->getRoutesCache ??= collect($this->router->getRoutes()->get('GET'))
            ->sortBy(fn (Route $route): bool => $route->isFallback)
            ->values();
    }

    /**
     * @param  array{scheme?: string, host?: string}  $parts
     */
    private function isOwnOrigin(array $parts): bool
    {
        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        if (! isset($parts['host'])) {
            return true;
        }

        $host = strtolower($parts['host']);
        $appUrl = config('app.url');
        $appHost = is_string($appUrl) ? parse_url($appUrl, PHP_URL_HOST) : null;

        return $host === strtolower($this->request->getHost())
            || (is_string($appHost) && $host === strtolower($appHost));
    }
}
