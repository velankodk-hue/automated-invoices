<?php

declare(strict_types=1);

use App\Livewire\Pages\Account;
use App\Models\User;
use Livewire\Livewire;

it('saves the profile from the account page', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Account::class)
        ->set('name', 'Renamed')
        ->call('saveProfile')
        ->assertHasNoErrors()
        ->assertDispatched('toast');

    expect($user->fresh()?->name)->toBe('Renamed');
});

it('asks for the password when the email changes', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Account::class)
        ->set('email', 'other@example.com')
        ->assertSee('Needed to change your email address.')
        ->call('saveProfile')
        ->assertHasErrors('current_password');
});

it('clears the password fields after a failed change', function (): void {
    Livewire::actingAs(User::factory()->create())
        ->test(Account::class)
        ->set('tab', 'password')
        ->set('currentPassword', 'wrong')
        ->set('password', 'a-new-password')
        ->set('passwordConfirmation', 'a-new-password')
        ->call('savePassword')
        ->assertHasErrors('current_password')
        ->assertSet('currentPassword', '')
        ->assertSet('password', '');
});

it('saves the language and reloads the page', function (): void {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Account::class)
        ->set('locale', 'da')
        ->call('saveLocale')
        ->assertRedirect(route('account', ['tab' => 'language']));

    expect($user->fresh()?->locale->value)->toBe('da');
});
