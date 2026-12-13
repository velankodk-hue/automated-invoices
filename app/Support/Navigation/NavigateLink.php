<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

        try {
            $route = $this->router->getRoutes()->match(Request::create($href));
        } catch (HttpException) {
            return false;
        }

        return $route->getAction('livewire_component') !== null;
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
