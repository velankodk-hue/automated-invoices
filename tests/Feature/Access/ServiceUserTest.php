<?php

declare(strict_types=1);

use App\Actions\Ingest\CreateIngestToken;
use App\Actions\Ingest\EnsureSourceServiceUser;
use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\CreateSuperAdmin;
use App\Actions\Users\DeactivateUser;
use App\Enums\Role;
use App\Livewire\Settings\Users;
use App\Models\User;
use App\Support\TwoFactorRequirement;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->source = cdsSource();
    $this->serviceUser = app(EnsureSourceServiceUser::class)->handle($this->source);
});

it('creates one service user per source and reuses it', function (): void {
    expect(app(EnsureSourceServiceUser::class)->handle($this->source)->is($this->serviceUser))->toBeTrue()
        ->and($this->serviceUser->name)->toBe('cds-scheduler')
        ->and($this->serviceUser->email)->toBe('cds-scheduler@service.invalid')
        ->and($this->serviceUser->roleName())->toBeNull()
        ->and(User::query()->where('service_source_id', $this->source->id)->count())->toBe(1);
});

it('can never sign in through the web, even with the right password', function (): void {
    $this->serviceUser->forceFill(['password' => 'password'])->save();

    $this->post(route('login.store'), ['email' => $this->serviceUser->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('is signed out if it ever has a web session', function (): void {
    $this->actingAs($this->serviceUser->fresh() ?? $this->serviceUser)->get(route('dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
});

it('is not listed or opened among the users', function (): void {
    $admin = superAdmin();

    Livewire::actingAs($admin)->test(Users::class)
        ->assertDontSee('cds-scheduler')
        ->call('openUser', $this->serviceUser->id)
        ->assertSet('selectedUserId', null);
});

it('cannot be promoted, given a role or deactivated', function (Closure $action): void {
    $action($this->serviceUser);
})->with([
    'promoted to super admin' => [fn (User $user) => app(CreateSuperAdmin::class)->handle(['name' => 'x', 'email' => $user->email, 'password' => 'Secret-password-123'], promote: true)],
    'given a role' => [fn (User $user) => app(ChangeUserRole::class)->handle(superAdmin(), $user, Role::Billing->value)],
    'deactivated' => [fn (User $user) => app(DeactivateUser::class)->handle(superAdmin(), $user)],
])->throws(ValidationException::class, "This is a service account for an import source; it can't be managed here.");

it('never counts as the other active super admin', function (): void {
    $admin = superAdmin();
    // Even if a service user somehow held the role, the last real super admin stays protected.
    $this->serviceUser->assignRole(Role::SuperAdmin->value);

    app(ChangeUserRole::class)->handle($admin, $admin, Role::Billing->value);
})->throws(ValidationException::class, "You can't remove the last active super admin.");

it('is never asked for two-factor authentication', function (): void {
    $admin = superAdmin();
    $this->serviceUser->assignRole(Role::SuperAdmin->value);

    expect(app(TwoFactorRequirement::class)->appliesTo($this->serviceUser))->toBeFalse()
        ->and(app(TwoFactorRequirement::class)->appliesTo($admin))->toBeTrue();
});

it('gets tokens with exactly the source\'s ingest ability and an expiry', function (): void {
    $this->freezeTime();
    app(CreateIngestToken::class)->handle(superAdmin(), $this->source, 'Scheduled task');

    $token = PersonalAccessToken::query()->sole();

    expect($token->abilities)->toBe(['ingest:cds'])
        ->and($token->tokenable_id)->toBe($this->serviceUser->id)
        ->and($token->expires_at?->toDateString())->toBe(now()->addDays(365)->toDateString());
});
