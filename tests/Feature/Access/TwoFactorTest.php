<?php

declare(strict_types=1);

use App\Actions\Account\ConfirmPassword;
use App\Actions\Account\EnableTwoFactor;
use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Account\TwoFactor;
use App\Models\User;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;

function currentCode(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt((string) $user->fresh()?->two_factor_secret));
}

beforeEach(function (): void {
    $this->user = userWithRole(Role::Billing, twoFactor: false);
});

it('asks for the password before any change', function (): void {
    Livewire::actingAs($this->user)->test(TwoFactor::class)
        ->assertSee(__('Confirm your password to change it.'))
        ->call('enable')
        ->assertStatus(423);

    expect($this->user->fresh()?->two_factor_secret)->toBeNull();
});

it('rejects a wrong password', function (): void {
    Livewire::actingAs($this->user)->test(TwoFactor::class)
        ->set('confirmPassword', 'wrong')
        ->call('submitPassword')
        ->assertHasErrors('confirm_password')
        ->assertSet('confirmPassword', '');

    expect(ConfirmPassword::isRecent(session()->driver()))->toBeFalse();
});

it('enables two-factor end to end: QR code, confirm, recovery codes once', function (): void {
    $component = Livewire::actingAs($this->user)->test(TwoFactor::class)
        ->set('confirmPassword', 'password')
        ->call('submitPassword')
        ->assertHasNoErrors()
        ->call('enable')
        ->assertSee('<svg', escape: false)
        ->assertSee(decrypt((string) $this->user->fresh()?->two_factor_secret));

    expect($this->user->fresh()?->hasTwoFactorEnabled())->toBeFalse();

    $component->set('code', '000000')->call('confirm')->assertHasErrors('code');

    $codes = $this->user->fresh()?->recoveryCodes() ?? [];
    $component->set('code', currentCode($this->user))
        ->call('confirm')
        ->assertHasNoErrors()
        ->assertSet('showRecoveryCodes', true)
        ->assertSee($codes[0]);

    expect($this->user->fresh()?->hasTwoFactorEnabled())->toBeTrue()
        ->and(Activity::query()->where('event', AuditEvent::TwoFactorEnabled->value)->count())->toBe(1);

    Livewire::actingAs($this->user->fresh())->test(TwoFactor::class)->assertDontSee($codes[0]);
});

it('regenerates recovery codes and shows the new set', function (): void {
    $user = userWithRole(Role::Billing);
    $old = $user->recoveryCodes();
    session()->put(ConfirmPassword::SESSION_KEY, time());

    Livewire::actingAs($user)->test(TwoFactor::class)
        ->call('regenerate')
        ->assertSet('showRecoveryCodes', true)
        ->assertDontSee($old[0]);

    expect($user->fresh()?->recoveryCodes())->not->toBe($old)->toHaveCount(8);
});

it('disables two-factor after the password is confirmed', function (): void {
    $user = userWithRole(Role::Billing);

    $component = Livewire::actingAs($user)->test(TwoFactor::class);
    $component->call('disable')->assertStatus(423);
    expect($user->fresh()?->hasTwoFactorEnabled())->toBeTrue();

    session()->put(ConfirmPassword::SESSION_KEY, time());
    Livewire::actingAs($user)->test(TwoFactor::class)->call('disable')->assertHasNoErrors();

    expect($user->fresh()?->hasTwoFactorEnabled())->toBeFalse()
        ->and(Activity::query()->where('event', AuditEvent::TwoFactorDisabled->value)->count())->toBe(1);
});

it('logs in with the authenticator code after the password', function (): void {
    $user = userWithRole(Role::Billing);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['code' => currentCode($user)])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()?->last_login_at)->not->toBeNull();
});

it('hides "Turn off" from admins who must keep two-factor', function (): void {
    $admin = superAdmin();
    session()->put(ConfirmPassword::SESSION_KEY, time());

    Livewire::actingAs($admin)->test(TwoFactor::class)
        ->assertSee(__('New recovery codes'))
        ->assertDontSee(__('Turn off two-factor'));
});

it('refuses to turn off two-factor for an admin who must keep it', function (): void {
    $admin = superAdmin();
    session()->put(ConfirmPassword::SESSION_KEY, time());

    Livewire::actingAs($admin)->test(TwoFactor::class)->call('disable')->assertForbidden();

    expect($admin->fresh()?->hasTwoFactorEnabled())->toBeTrue();
});

it('closes Fortify\'s own two-factor endpoints, which would bypass the audit and the requirement', function (string $method, string $route): void {
    $admin = superAdmin();
    session()->put(ConfirmPassword::SESSION_KEY, time());

    $this->actingAs($admin)->json($method, route($route))->assertNotFound();

    expect($admin->fresh()?->hasTwoFactorEnabled())->toBeTrue();
})->with([
    ['DELETE', 'two-factor.disable'],
    ['POST', 'two-factor.enable'],
    ['POST', 'two-factor.confirm'],
    ['GET', 'two-factor.qr-code'],
    ['GET', 'two-factor.secret-key'],
    ['GET', 'two-factor.recovery-codes'],
    ['POST', 'two-factor.regenerate-recovery-codes'],
]);

it('never replaces the secret of a confirmed setup', function (): void {
    $user = userWithRole(Role::Billing);
    $secret = $user->two_factor_secret;

    app(EnableTwoFactor::class)->handle($user);

    expect($user->fresh()?->two_factor_secret)->toBe($secret)
        ->and($user->fresh()?->hasTwoFactorEnabled())->toBeTrue();
});

it('keeps Horizon behind the two-factor requirement', function (): void {
    $this->actingAs(superAdmin())->get('/horizon')->assertOk();

    $this->actingAs(userWithRole(Role::SuperAdmin, ['created_at' => now()->subDays(8)], twoFactor: false))->get('/horizon')
        ->assertRedirect(route('account', ['tab' => 'two-factor']));
});
