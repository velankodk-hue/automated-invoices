<?php

declare(strict_types=1);

use App\Enums\Locale;

it('switches a signed-in user to Danish and remembers it', function (): void {
    $user = userWithRole(App\Enums\Role::Viewer);

    $this->actingAs($user)
        ->from(route('hires'))
        ->post(route('locale.update'), ['locale' => 'da'])
        ->assertRedirect(route('hires'));

    expect($user->fresh()?->locale)->toBe(Locale::Da);

    $this->actingAs($user->fresh())
        ->get(route('hires'))
        ->assertSee('Ture')
        ->assertSee('Kræver handling')
        ->assertSee('lang="da"', escape: false);
});

it('switches back to English', function (): void {
    $user = userWithRole(App\Enums\Role::Viewer, ['locale' => Locale::Da]);

    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'en']);

    $this->actingAs($user->fresh())->get(route('hires'))->assertSee('Needs attention');
});

it('rejects an unknown language', function (): void {
    $user = userWithRole(App\Enums\Role::Viewer);

    $this->actingAs($user)
        ->post(route('locale.update'), ['locale' => 'de'])
        ->assertSessionHasErrors('locale');

    expect($user->fresh()?->locale)->toBe(Locale::En);
});

it('lets a guest pick the language of the login page', function (): void {
    $this->post(route('locale.update'), ['locale' => 'da'])->assertRedirect();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Log ind')
        ->assertSee('Glemt din adgangskode?');
});

it('shows Danish validation messages to Danish users', function (): void {
    $this->post(route('locale.update'), ['locale' => 'da']);

    $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'E-mail eller adgangskode er forkert.']);
});
