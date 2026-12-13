<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Pages\Account;
use Spatie\Activitylog\Models\Activity;

it('records the login time and an activity entry with the IP', function (): void {
    $user = userWithRole(Role::Viewer, twoFactor: false);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'], ['REMOTE_ADDR' => '203.0.113.7'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    $entry = Activity::query()->where('event', AuditEvent::LoggedIn->value)->sole();

    expect($user->fresh()?->last_login_at)->not->toBeNull()
        ->and($entry->subject_id)->toBe($user->id)
        ->and($entry->causer_id)->toBe($user->id)
        ->and($entry->properties?->get('ip'))->toBe('203.0.113.7');
});

it('refuses a deactivated account with a clear message', function (): void {
    $user = userWithRole(Role::Billing, ['is_active' => false]);

    $this->from(route('login'))
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('This account has been deactivated.')]);

    $this->assertGuest();
});

it('does not reveal a deactivated account to someone without the password', function (): void {
    $user = userWithRole(Role::Billing, ['is_active' => false]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('logs a user out on their next request once deactivated', function (): void {
    $user = userWithRole(Role::Billing);
    $this->actingAs($user)->get(route('hires'))->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get(route('hires'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('logs a user out on their next Livewire request once deactivated', function (): void {
    $user = userWithRole(Role::Billing);
    $this->actingAs($user);

    $user->forceFill(['is_active' => false])->save();

    $this->withHeader('X-Livewire', 'true')->get(route('account'))->assertUnauthorized();
    $this->assertGuest();
});

it('still asks for the two-factor code before recording a login', function (): void {
    $user = userWithRole(Role::Billing);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    expect($user->fresh()?->last_login_at)->toBeNull();
});

it('sends an admin without two-factor to the setup until it is on', function (): void {
    $admin = superAdmin(['created_at' => now()->subDays(8)]);
    $admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

    $this->actingAs($admin)->get(route('hires'))->assertRedirect(route('account', ['tab' => 'two-factor']));
    $this->get(route('account', ['tab' => 'two-factor']))->assertOk()->assertSee(__('Set up two-factor to continue'));
});

it('lets admins without two-factor in when the requirement is off', function (): void {
    app(App\Actions\Settings\UpdateSecuritySettings::class)->handle(superAdmin(), false, 7);
    $admin = userWithRole(Role::SuperAdmin, ['created_at' => now()->subDays(8)], twoFactor: false);

    $this->actingAs($admin)->get(route('hires'))->assertOk();
});

it('never sends non-admins to the two-factor setup', function (): void {
    $this->actingAs(userWithRole(Role::Viewer, twoFactor: false))->get(route('hires'))->assertOk();
});

it('keeps the account page reachable for a blocked admin', function (): void {
    $admin = userWithRole(Role::SuperAdmin, ['created_at' => now()->subDays(8)], twoFactor: false);

    Livewire\Livewire::actingAs($admin)->test(Account::class, ['tab' => 'two-factor'])->assertOk();
});
