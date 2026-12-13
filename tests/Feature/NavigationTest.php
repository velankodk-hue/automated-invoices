<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Livewire\Navigation\MenuBadge;
use App\Livewire\Pages\Account;
use App\Support\Navigation\NavigateLink;
use App\Support\Navigation\NavigateRequest;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function navigateHeaders(): array
{
    return [NavigateRequest::HEADER => '1'];
}

it('opens the sidebar items with wire:navigate, prefetching on hover', function (): void {
    $html = $this->actingAs(superAdmin())->get(route('dashboard'))->assertOk()->getContent();

    foreach (['dashboard', 'hires', 'invoices', 'clients', 'payment-links', 'imports', 'settings'] as $route) {
        expect($html)->toMatch('~<a\s+href="'.preg_quote(route($route), '~').'"\s+wire:navigate\.hover\s+wire:current~');
    }
});

it('persists the sidebar, the toasts and the page announcer across navigation', function (): void {
    $this->actingAs(superAdmin())->get(route('dashboard'))
        ->assertSee('x-persist="sidebar"', escape: false)
        ->assertSee('x-persist="toasts"', escape: false)
        ->assertSee('x-persist="page-announcer"', escape: false)
        ->assertSee('id="page-announcer"', escape: false);
});

it('opens Account from the user menu with wire:navigate, but posts Log out and the language switch', function (): void {
    $html = $this->actingAs(superAdmin())->get(route('dashboard'))->getContent();

    expect($html)
        ->toMatch('~href="'.preg_quote(route('account'), '~').'"\s+wire:navigate~')
        ->toContain('<form method="POST" action="'.route('logout').'">')
        ->toContain('action="'.route('locale.update').'"')
        ->not->toMatch('~action="'.preg_quote(route('logout'), '~').'"[^>]*wire:navigate~');
});

it('marks the tracked assets and exposes the build id', function (): void {
    $this->actingAs(superAdmin())->get(route('dashboard'))
        ->assertSee('name="build-id"', escape: false)
        ->assertSee('name="unsaved-changes-message"', escape: false);
});

it('never uses wire:navigate on the guest pages', function (string $url): void {
    $this->get($url)->assertOk()->assertDontSee('wire:navigate', escape: false);
})->with([
    'login' => fn (): string => route('login'),
    'forgot password' => fn (): string => route('password.request'),
]);

it('navigates only to app pages', function (string $href, bool $expected): void {
    expect(app(NavigateLink::class)->shouldNavigate($href))->toBe($expected);
})->with([
    'app page' => [fn (): string => route('hires'), true],
    'app page with a query' => [fn (): string => route('settings', ['tab' => 'logs']), true],
    'relative app page' => ['/invoices', true],
    'login' => [fn (): string => route('login'), false],
    'two-factor challenge' => [fn (): string => route('two-factor.login'), false],
    'password reset' => [fn (): string => route('password.request'), false],
    'invitation' => [fn (): string => route('invitation.accept', ['token' => 'abc']), false],
    'logout (POST only)' => [fn (): string => route('logout'), false],
    'Horizon' => ['/horizon', false],
    'redirect route' => ['/', false],
    'unknown path' => ['/nowhere', false],
    'external site' => ['https://secure.e-conomic.com/', false],
    'same path on another host' => ['https://example.org/hires', false],
    'mailto' => ['mailto:someone@example.com', false],
    'fragment' => ['#main', false],
    'empty' => ['', false],
]);

it('lets the navigate prop override the default', function (): void {
    expect(app(NavigateLink::class)->shouldNavigate('/hires', false))->toBeFalse()
        ->and(app(NavigateLink::class)->shouldNavigate('https://example.org/', true))->toBeTrue()
        ->and(app(NavigateLink::class)->shouldNavigate(null, true))->toBeFalse();
});

it('refuses a forbidden page to a navigate request just like a normal one', function (): void {
    $viewer = userWithRole(Role::Viewer);

    $this->actingAs($viewer)->get(route('settings'))->assertForbidden();
    $this->actingAs($viewer)->get(route('settings'), navigateHeaders())->assertForbidden();
});

it('loads the login page in full when a navigate request comes from a guest', function (): void {
    $this->get(route('hires'))->assertRedirect(route('login'));

    $this->get(route('hires'), navigateHeaders())
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('window.location.replace('.Illuminate\Support\Js::from(route('login'))->toHtml().')', escape: false);
});

it('logs a deactivated user out and loads the login page in full on a navigate request', function (): void {
    $user = userWithRole(Role::Billing, ['is_active' => false]);

    $this->actingAs($user)->get(route('hires'), navigateHeaders())
        ->assertOk()
        ->assertSee(Illuminate\Support\Js::from(route('login'))->toHtml(), escape: false)
        ->assertSessionHasErrors(['email' => __('This account has been deactivated.')]);

    $this->assertGuest();
});

it('sends an administrator without two-factor to the two-factor tab in full on a navigate request', function (): void {
    $admin = userWithRole(Role::SuperAdmin, ['created_at' => now()->subDays(30)], twoFactor: false);

    $this->actingAs($admin)->get(route('hires'))
        ->assertRedirect(route('account', ['tab' => 'two-factor']));

    $this->actingAs($admin)->get(route('hires'), navigateHeaders())
        ->assertOk()
        ->assertSee(Illuminate\Support\Js::from(route('account', ['tab' => 'two-factor']))->toHtml(), escape: false);
});

it('passes a redirect to anything but an http(s) URL or a same-site path through unchanged', function (string $target): void {
    Route::middleware('web')->get('/_test/odd-redirect', fn () => redirect()->away($target));

    $this->get('/_test/odd-redirect', navigateHeaders())
        ->assertStatus(302)
        ->assertDontSee('window.location.replace', escape: false);
})->with([
    'javascript' => ['javascript:alert(1)'],
    'leading space' => [' javascript:alert(1)'],
    'tab inside the scheme' => ["java\tscript:alert(1)"],
    'control character' => ["\x01javascript:alert(1)"],
    'protocol-relative' => ['//evil.example/'],
    'backslash host' => ['/\\evil.example/'],
]);

it('turns a redirect to a same-site path into a full page load', function (): void {
    Route::middleware('web')->get('/_test/path-redirect', fn () => redirect()->away('/dashboard'));

    $this->get('/_test/path-redirect', navigateHeaders())
        ->assertOk()
        ->assertSee("window.location.replace('\\/dashboard')", escape: false);
});

it('does not touch the parameters of the route being rendered', function (): void {
    Route::middleware('web')->get('/_test/things/{thing}', fn (string $thing): string => $thing)->name('test.thing');
    $this->get('/_test/things/first');
    $current = request()->route();
    $before = $current?->parameters();

    app(NavigateLink::class)->shouldNavigate('/_test/things/second');

    expect($current?->parameters())->toBe($before);
});

it('leaves a navigate request that is not redirected alone', function (): void {
    $this->actingAs(superAdmin())->get(route('hires'), navigateHeaders())
        ->assertOk()
        ->assertSee('x-persist="sidebar"', escape: false)
        ->assertDontSee('window.location.replace', escape: false);
});

it('renders the hires badge as its own component that re-renders after navigation', function (): void {
    $this->actingAs(superAdmin())->get(route('dashboard'))
        ->assertSeeLivewire(MenuBadge::class);

    Livewire::actingAs(superAdmin())
        ->test(MenuBadge::class, ['route' => 'hires'])
        ->assertOk()
        ->dispatch('page-changed')
        ->assertOk()
        ->assertDontSee('bg-attention-badge', escape: false);
});

it('gives no badge for an item the user cannot see', function (): void {
    $this->actingAs(userWithRole(Role::Viewer));

    expect(app(App\Support\Navigation\MainMenu::class)->badgeCount('settings'))->toBe(0)
        ->and(app(App\Support\Navigation\MainMenu::class)->badgeCount('nowhere'))->toBe(0);
});

it('tells the persisted sidebar about a new name', function (): void {
    $user = superAdmin(['name' => 'Old Name']);

    Livewire::actingAs($user)
        ->test(Account::class)
        ->set('name', 'New Person')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->assertDispatched('profile-updated', name: 'New Person', initials: 'NP');
});

it('leaves preload tags out of navigate responses, which would re-insert them', function (): void {
    $preloads = ['rel="preload" as="font"', 'rel="modulepreload"'];
    $this->withVite();
    $user = superAdmin();

    $full = $this->actingAs($user)->get(route('dashboard'))->getContent();
    $navigate = $this->actingAs($user)->get(route('dashboard'), navigateHeaders())->getContent();

    foreach ($preloads as $preload) {
        expect($full)->toContain($preload)
            ->and($navigate)->not->toContain($preload);
    }
});

it('renders each persisted element, the toasts and the announcer exactly once', function (array $headers): void {
    $html = $this->actingAs(superAdmin())->get(route('settings', ['tab' => 'invoicing']), $headers)->assertOk()->getContent();

    expect(substr_count($html, 'x-persist="sidebar"'))->toBe(1)
        ->and(substr_count($html, 'x-persist="toasts"'))->toBe(1)
        ->and(substr_count($html, 'x-persist="page-announcer"'))->toBe(1)
        ->and(substr_count($html, 'id="page-announcer"'))->toBe(1)
        ->and(substr_count($html, 'x-on:toast.window'))->toBe(1)
        ->and(substr_count($html, 'id="main-navigation"'))->toBe(1);
})->with([
    'full page load' => [[]],
    'wire:navigate request' => [[NavigateRequest::HEADER => '1']],
]);
