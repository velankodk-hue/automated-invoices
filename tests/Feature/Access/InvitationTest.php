<?php

declare(strict_types=1);

use App\Actions\Users\InviteUser;
use App\Actions\Users\ResendInvitation;
use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Settings\Users;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Notification::fake();
    $this->admin = superAdmin(['name' => 'Ada Admin']);
});

function invitationToken(User $user): string
{
    $token = null;
    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    return (string) $token;
}

it('invites a user from the Users screen', function (): void {
    Livewire::actingAs($this->admin)->test(Users::class)
        ->call('openInvite')
        ->set('inviteName', 'Bo Billing')
        ->set('inviteEmail', 'Bo@Example.com')
        ->set('inviteRole', 'billing')
        ->set('inviteLocale', 'da')
        ->call('invite')
        ->assertHasNoErrors()
        ->assertSet('showInvite', false)
        ->assertDispatched('toast');

    $user = User::query()->where('email', 'bo@example.com')->sole();

    expect($user->roleName())->toBe('billing')
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('', $user->password))->toBeFalse()
        ->and(Activity::query()->where('event', AuditEvent::UserInvited->value)->sole()->causer_id)->toBe($this->admin->id);
});

it('sends the invitation in the invitee\'s language', function (string $locale, string $subject, string $button): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => $locale]);

    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $notification, array $channels, User $notifiable, ?string $sentLocale) use ($locale, $subject, $button): bool {
        app()->setLocale((string) $sentLocale);
        $mail = $notification->toMail($notifiable);

        return $sentLocale === $locale
            && $mail->subject === $subject
            && $mail->actionText === $button
            && str_contains((string) $mail->actionUrl, route('invitation.accept', ['token' => $notification->token]))
            && str_contains(implode(' ', $mail->introLines), 'Ada Admin');
    });
})->with([
    'English' => ['en', "You've been invited to Automated Invoices", 'Choose a password'],
    'Danish' => ['da', 'Du er inviteret til Automated Invoices', 'Vælg adgangskode'],
]);

it('lets the invitee choose a password and signs them in', function (): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);
    $token = invitationToken($user);

    $this->get(route('invitation.accept', ['token' => $token, 'email' => $user->email]))
        ->assertOk()
        ->assertSee(__('Activate account'));

    $this->post(route('invitation.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'a-long-new-password',
        'password_confirmation' => 'a-long-new-password',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(Hash::check('a-long-new-password', (string) $user->fresh()?->password))->toBeTrue()
        ->and($user->fresh()?->last_login_at)->not->toBeNull();
});

it('keeps the invitation link valid for 7 days', function (int $days, bool $works): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);
    $token = invitationToken($user);

    $this->travel($days)->days();

    $response = $this->post(route('invitation.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'a-long-new-password',
        'password_confirmation' => 'a-long-new-password',
    ]);

    $works ? $response->assertRedirect(route('dashboard')) : $response->assertSessionHasErrors('email');
})->with([
    'day 6' => [6, true],
    'day 8' => [8, false],
]);

it('accepts each invitation link only once', function (): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);
    $token = invitationToken($user);
    $payload = ['token' => $token, 'email' => $user->email, 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password'];

    $this->post(route('invitation.store'), $payload)->assertRedirect(route('dashboard'));
    auth()->logout();

    $this->post(route('invitation.store'), $payload)->assertSessionHasErrors('email');
});

it('refuses a deactivated invitee', function (): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);
    $token = invitationToken($user);
    $user->forceFill(['is_active' => false])->save();

    $this->post(route('invitation.store'), [
        'token' => $token, 'email' => $user->email, 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password',
    ])->assertSessionHasErrors(['email' => __('This account has been deactivated.')]);

    $this->assertGuest();
});

it('resends an invitation with a new link', function (): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);

    app(ResendInvitation::class)->handle($this->admin, $user);

    Notification::assertSentToTimes($user, UserInvitation::class, 2);
});

it('does not resend to someone who has signed in', function (): void {
    app(ResendInvitation::class)->handle($this->admin, userWithRole(Role::Viewer, ['last_login_at' => now()]));
})->throws(ValidationException::class);

it('rejects an email that is already in use', function (): void {
    app(InviteUser::class)->handle($this->admin, ['name' => 'Ada', 'email' => $this->admin->email, 'role' => 'viewer', 'locale' => 'en']);
})->throws(ValidationException::class);

it('never accepts a password reset token as an invitation', function (): void {
    $user = userWithRole(Role::Viewer, ['email' => 'reader@example.com', 'last_login_at' => null], twoFactor: false);
    $resetToken = Password::broker('users')->createToken($user);

    $this->post(route('invitation.store'), [
        'token' => $resetToken, 'email' => $user->email, 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(Hash::check('a-long-new-password', (string) $user->fresh()?->password))->toBeFalse();
});

it('refuses an invitation for someone who has already signed in or set up two-factor', function (array $state): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);
    $token = invitationToken($user);
    $user->forceFill($state)->save();

    $this->post(route('invitation.store'), [
        'token' => $token, 'email' => $user->email, 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
})->with([
    'signed in' => [fn (): array => ['last_login_at' => now()]],
    'two-factor' => [fn (): array => ['two_factor_secret' => encrypt('SECRETSECRETSECR')]],
]);

it('does not reveal a deactivated account to someone without a valid link', function (): void {
    $user = userWithRole(Role::Viewer, ['is_active' => false]);

    $this->post(route('invitation.store'), [
        'token' => 'not-a-real-token', 'email' => $user->email, 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password',
    ])->assertSessionHasErrors(['email' => __('This invitation link is invalid or has expired. Ask an administrator to send a new one.')]);
});

it('throttles resending an invitation', function (): void {
    $user = app(InviteUser::class)->handle($this->admin, ['name' => 'Vi', 'email' => 'vi@example.com', 'role' => 'viewer', 'locale' => 'en']);

    foreach (range(1, 3) as $attempt) {
        app(ResendInvitation::class)->handle($this->admin, $user);
    }

    app(ResendInvitation::class)->handle($this->admin, $user);
})->throws(ValidationException::class);
