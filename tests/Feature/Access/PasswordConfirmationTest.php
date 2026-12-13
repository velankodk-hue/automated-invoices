<?php

declare(strict_types=1);

use App\Enums\AgreementStatus;
use App\Enums\Role;
use App\Livewire\Settings\EconomicConnection;
use App\Livewire\Settings\Security;
use App\Livewire\Settings\Users;
use App\Models\EconomicAgreement;
use App\Settings\SecuritySettings;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

describe('connecting or replacing e-conomic', function (): void {
    it('asks for the password before the token can be entered', function (): void {
        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->assertSet('showPasswordConfirmation', true)
            ->assertSet('afterPasswordConfirmed', 'openConnect')
            ->assertSet('showConnect', false);
    });

    it('opens the token dialog once the password is confirmed', function (): void {
        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->set('confirmablePassword', 'password')
            ->call('submitPasswordConfirmation')
            ->assertHasNoErrors()
            ->assertSet('showPasswordConfirmation', false)
            ->assertSet('confirmablePassword', '')
            ->assertSet('showConnect', true);
    });

    it('keeps the dialog closed after a wrong password', function (): void {
        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->set('confirmablePassword', 'wrong-password')
            ->call('submitPasswordConfirmation')
            ->assertHasErrors('confirm_password')
            ->assertSet('confirmablePassword', '')
            ->assertSet('showConnect', false);
    });

    it('locks the prompt after too many wrong passwords', function (): void {
        $component = Livewire::actingAs(superAdmin())->test(EconomicConnection::class)->call('openConnect');

        foreach (range(1, App\Support\PasswordAttempts::MAX_ATTEMPTS) as $attempt) {
            $component->set('confirmablePassword', 'wrong-password')->call('submitPasswordConfirmation');
        }

        $component->set('confirmablePassword', 'password')
            ->call('submitPasswordConfirmation')
            ->assertHasErrors('current_password')
            ->assertSet('showConnect', false);
    });

    it('forgets a typed password when the modal is closed without submitting', function (): void {
        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->set('confirmablePassword', 'password')
            ->set('showPasswordConfirmation', false)
            ->assertSet('confirmablePassword', '')
            ->assertSet('afterPasswordConfirmed', null)
            ->assertSet('showConnect', false);
    });

    it('does not ask again within the password timeout', function (): void {
        confirmPasswordInSession();

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->assertSet('showPasswordConfirmation', false)
            ->assertSet('showConnect', true);
    });

    it('asks again once the password timeout has passed', function (): void {
        // ConfirmPassword compares with time(), which test time travel does not move.
        session()->put(App\Actions\Account\ConfirmPassword::SESSION_KEY, time() - (int) config('auth.password_timeout') - 1);

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('openConnect')
            ->assertSet('showPasswordConfirmation', true);
    });

    it('refuses a connect call that skipped the prompt', function (): void {
        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('grantToken', 'some-token')
            ->call('connect')
            ->assertStatus(423);

        expect(EconomicAgreement::query()->exists())->toBeFalse();
    });

    it('does not let the browser choose the method to run after confirming', function (): void {
        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->set('afterPasswordConfirmed', 'disconnect');
    })->throws(CannotUpdateLockedPropertyException::class);
});

describe('disconnecting e-conomic', function (): void {
    it('asks for the password, then for the disconnect confirmation', function (): void {
        $agreement = EconomicAgreement::factory()->create();

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('askDisconnect')
            ->assertSet('showPasswordConfirmation', true)
            ->assertSet('confirmDisconnect', false)
            ->set('confirmablePassword', 'password')
            ->call('submitPasswordConfirmation')
            ->assertSet('confirmDisconnect', true)
            ->call('disconnect');

        expect($agreement->refresh()->status)->toBe(AgreementStatus::Revoked);
    });

    it('refuses a disconnect call that skipped the prompt', function (): void {
        $agreement = EconomicAgreement::factory()->create();

        Livewire::actingAs(superAdmin())->test(EconomicConnection::class)
            ->call('disconnect')
            ->assertStatus(423);

        expect($agreement->refresh()->status)->toBe(AgreementStatus::Connected);
    });
});

describe('the Security switch', function (): void {
    it('saves only after the password is confirmed', function (): void {
        $component = Livewire::actingAs(superAdmin())->test(Security::class)
            ->set('requireTwoFactorForAdmins', false)
            ->call('save')
            ->assertSet('showPasswordConfirmation', true);

        expect(app(SecuritySettings::class)->require_two_factor_for_admins)->toBeTrue();

        $component->set('confirmablePassword', 'password')
            ->call('submitPasswordConfirmation')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        expect(app(SecuritySettings::class)->refresh()->require_two_factor_for_admins)->toBeFalse();
    });

    it('does not save after a wrong password', function (): void {
        Livewire::actingAs(superAdmin())->test(Security::class)
            ->set('requireTwoFactorForAdmins', false)
            ->call('save')
            ->set('confirmablePassword', 'wrong-password')
            ->call('submitPasswordConfirmation')
            ->assertHasErrors('confirm_password');

        expect(app(SecuritySettings::class)->refresh()->require_two_factor_for_admins)->toBeTrue();
    });

    it('saves straight away within the password timeout', function (): void {
        confirmPasswordInSession();

        Livewire::actingAs(superAdmin())->test(Security::class)
            ->set('requireTwoFactorForAdmins', false)
            ->call('save')
            ->assertSet('showPasswordConfirmation', false);

        expect(app(SecuritySettings::class)->refresh()->require_two_factor_for_admins)->toBeFalse();
    });
});

describe("resetting another user's two-factor", function (): void {
    it('asks for the password before the reset confirmation', function (): void {
        $target = userWithRole(Role::Billing);

        Livewire::actingAs(superAdmin())->test(Users::class)
            ->call('openUser', $target->id)
            ->call('askResetTwoFactor')
            ->assertSet('showPasswordConfirmation', true)
            ->assertSet('confirmResetTwoFactor', false)
            ->set('confirmablePassword', 'password')
            ->call('submitPasswordConfirmation')
            ->assertSet('confirmResetTwoFactor', true)
            ->call('resetTwoFactor')
            ->assertHasNoErrors();

        expect($target->refresh()->hasTwoFactorEnabled())->toBeFalse();
    });

    it('does not reset after a wrong password', function (): void {
        $target = userWithRole(Role::Billing);

        Livewire::actingAs(superAdmin())->test(Users::class)
            ->call('openUser', $target->id)
            ->call('askResetTwoFactor')
            ->set('confirmablePassword', 'wrong-password')
            ->call('submitPasswordConfirmation')
            ->assertHasErrors('confirm_password')
            ->assertSet('confirmResetTwoFactor', false);

        expect($target->refresh()->hasTwoFactorEnabled())->toBeTrue();
    });

    it('refuses a reset call that skipped the prompt', function (): void {
        $target = userWithRole(Role::Billing);

        Livewire::actingAs(superAdmin())->test(Users::class)
            ->call('openUser', $target->id)
            ->call('resetTwoFactor')
            ->assertStatus(423);

        expect($target->refresh()->hasTwoFactorEnabled())->toBeTrue();
    });
});
