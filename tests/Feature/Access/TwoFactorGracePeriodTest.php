<?php

declare(strict_types=1);

use App\Actions\Settings\UpdateSecuritySettings;
use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Account\TwoFactor;
use App\Livewire\Settings\Security;
use App\Settings\SecuritySettings;
use App\Support\Format;
use App\Support\TwoFactorRequirement;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function adminWithoutTwoFactor(int $daysOld): App\Models\User
{
    return userWithRole(Role::SuperAdmin, ['created_at' => now()->subDays($daysOld)], twoFactor: false);
}

it('lets a new admin in during the grace period, with a reminder', function (): void {
    $this->freezeTime();
    $admin = adminWithoutTwoFactor(daysOld: 2);

    $this->actingAs($admin)->get(route('hires'))
        ->assertOk()
        ->assertSee(__('Set up two-factor authentication'))
        ->assertSee(Format::datetime(now()->addDays(5)));
});

it('blocks the admin once the grace period is over', function (): void {
    $admin = adminWithoutTwoFactor(daysOld: 8);

    $this->actingAs($admin)->get(route('hires'))->assertRedirect(route('account', ['tab' => 'two-factor']));
});

it('blocks straight away with a grace period of 0 days', function (): void {
    $settings = app(SecuritySettings::class);
    $settings->two_factor_grace_days = 0;
    $settings->save();

    $this->actingAs(adminWithoutTwoFactor(daysOld: 0))->get(route('hires'))
        ->assertRedirect(route('account', ['tab' => 'two-factor']));
});

it('shows no reminder to users who do not need two-factor or already have it', function (Closure $user): void {
    $this->actingAs($user())->get(route('hires'))
        ->assertOk()
        ->assertDontSee(__('Set up two-factor authentication'));
})->with([
    'billing without two-factor' => [fn (): App\Models\User => userWithRole(Role::Billing, twoFactor: false)],
    'admin with two-factor' => [fn (): App\Models\User => superAdmin()],
]);

it('tells the admin the deadline on the two-factor screen', function (): void {
    $this->freezeTime();
    $admin = adminWithoutTwoFactor(daysOld: 1);

    Livewire::actingAs($admin)->test(TwoFactor::class)
        ->assertSee(Format::datetime(now()->addDays(6)))
        ->assertDontSee(__('Set up two-factor to continue'));
});

it('still refuses turning off a confirmed setup during the grace period', function (): void {
    $admin = superAdmin(['created_at' => now()]);
    confirmPasswordInSession();

    Livewire::actingAs($admin)->test(TwoFactor::class)->call('disable')->assertForbidden();

    expect($admin->refresh()->hasTwoFactorEnabled())->toBeTrue();
});

it('counts the grace period from account creation', function (): void {
    $this->freezeTime();
    $admin = adminWithoutTwoFactor(daysOld: 3);

    expect(app(TwoFactorRequirement::class)->graceEndsAt($admin)?->toIso8601String())->toBe(now()->addDays(4)->toIso8601String());
});

it('saves the grace period with validation, an audit entry and a password confirmation', function (): void {
    confirmPasswordInSession();

    Livewire::actingAs(superAdmin())->test(Security::class)
        ->assertSet('twoFactorGraceDays', '7')
        ->set('twoFactorGraceDays', '')
        ->call('save')
        ->assertHasErrors('twoFactorGraceDays')
        ->set('twoFactorGraceDays', '91')
        ->call('save')
        ->assertHasErrors('twoFactorGraceDays')
        ->set('twoFactorGraceDays', '14')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(SecuritySettings::class)->refresh()->two_factor_grace_days)->toBe(14)
        ->and(Activity::query()->where('event', AuditEvent::SecuritySettingsChanged->value)->sole()->properties?->all())
        ->toEqual(['old' => ['two_factor_grace_days' => 7], 'new' => ['two_factor_grace_days' => 14]]);
});

it('refuses a negative grace period in the action', function (): void {
    app(UpdateSecuritySettings::class)->handle(superAdmin(), true, -1);
})->throws(ValidationException::class);
