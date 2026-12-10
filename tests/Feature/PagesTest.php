<?php

declare(strict_types=1);

use App\Models\User;

dataset('pages', [
    'dashboard' => ['dashboard', 'Dashboard'],
    'hires' => ['hires', 'Hires'],
    'invoices' => ['invoices', 'Invoices'],
    'clients' => ['clients', 'Clients'],
    'payment links' => ['payment-links', 'Payment links'],
    'imports' => ['imports', 'Imports'],
    'settings' => ['settings', 'Settings'],
    'account' => ['account', 'Account'],
]);

it('renders every section for a signed-in user', function (string $route, string $title): void {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk()
        ->assertSee($title)
        ->assertSee('aria-label="Main"', escape: false);
})->with('pages');

it('redirects guests to the login page', function (string $route): void {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('pages');

it('marks the current section in the sidebar', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('invoices'))
        ->assertSeeInOrder(['aria-current="page"', 'Invoices'], escape: false);
});

it('sends the home page to the dashboard', function (): void {
    $this->get('/')->assertRedirect('/dashboard');
});

it('keeps the settings tab in the query string and ignores unknown tabs', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('settings', ['tab' => 'sources']))
        ->assertOk()
        ->assertSeeInOrder(['aria-selected="true"', 'Sources'], escape: false);

    $this->actingAs($user)->get(route('settings', ['tab' => 'nope']))
        ->assertOk()
        ->assertSeeInOrder(['aria-selected="true"', 'e-conomic connection'], escape: false);
});

it('does not register the component gallery outside the local environment', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/_dev/components')
        ->assertNotFound();
});

it('shows the signed-in user in the sidebar with Account and Log out', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Umer Waqas', 'email' => 'umer@example.com']))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['aria-label="English"', 'aria-label="Dansk"', 'UW', 'Umer Waqas', 'umer@example.com', route('account'), route('logout')], escape: false);
});
