<?php

declare(strict_types=1);

use App\Actions\Account\UpdateLocale;
use App\Actions\Account\UpdatePassword;
use App\Actions\Account\UpdateProfile;
use App\Enums\Locale;
use App\Models\User;
use App\Support\PasswordAttempts;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->user = User::factory()->create(['email' => 'staff@example.com']);
    $this->actingAs($this->user);
});

it('updates the name without asking for the password', function (): void {
    app(UpdateProfile::class)->handle($this->user, ['name' => 'New Name', 'email' => 'staff@example.com']);

    expect($this->user->fresh()?->name)->toBe('New Name');
});

it('needs the current password to change the email address', function (): void {
    app(UpdateProfile::class)->handle($this->user, ['name' => 'Staff', 'email' => 'new@example.com']);
})->throws(ValidationException::class);

it('rejects a wrong current password when changing the email address', function (): void {
    try {
        app(UpdateProfile::class)->handle($this->user, [
            'name' => 'Staff',
            'email' => 'new@example.com',
            'current_password' => 'wrong-password',
        ]);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('current_password');
    }

    expect($this->user->fresh()?->email)->toBe('staff@example.com');
});

it('changes the email address with the current password and stores it lowercase', function (): void {
    app(UpdateProfile::class)->handle($this->user, [
        'name' => 'Staff',
        'email' => ' New@Example.COM ',
        'current_password' => 'password',
    ]);

    expect($this->user->fresh()?->email)->toBe('new@example.com');
});

it('does not allow an email address another user has', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    app(UpdateProfile::class)->handle($this->user, [
        'name' => 'Staff',
        'email' => 'taken@example.com',
        'current_password' => 'password',
    ]);
})->throws(ValidationException::class);

it('changes the password when the current one is right', function (): void {
    app(UpdatePassword::class)->handle($this->user, [
        'current_password' => 'password',
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ]);

    expect(Hash::check('a-new-password', (string) $this->user->fresh()?->password))->toBeTrue();
});

it('keeps the password when the current one is wrong or the confirmation differs', function (array $input): void {
    try {
        app(UpdatePassword::class)->handle($this->user, $input);
        $this->fail('Expected a validation error.');
    } catch (ValidationException) {
        expect(Hash::check('password', (string) $this->user->fresh()?->password))->toBeTrue();
    }
})->with([
    'wrong current password' => [['current_password' => 'nope', 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password']],
    'confirmation differs' => [['current_password' => 'password', 'password' => 'a-new-password', 'password_confirmation' => 'something-else']],
]);

it('saves a supported language', function (): void {
    expect(app(UpdateLocale::class)->handle($this->user, 'da'))->toBe(Locale::Da)
        ->and($this->user->fresh()?->locale)->toBe(Locale::Da);
});

it('rejects an unsupported language', function (mixed $locale): void {
    app(UpdateLocale::class)->handle($this->user, $locale);
})->with([
    'unknown code' => ['de'],
    'empty' => [''],
    'missing' => [null],
    'not a string' => [['da']],
])->throws(ValidationException::class);

it('locks the current-password check after too many wrong answers', function (): void {
    $attempt = fn (string $password) => app(UpdatePassword::class)->handle($this->user, [
        'current_password' => $password,
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ]);

    foreach (range(1, PasswordAttempts::MAX_ATTEMPTS) as $ignored) {
        try {
            $attempt('wrong-password');
        } catch (ValidationException) {
        }
    }

    try {
        $attempt('password');
        $this->fail('Expected the check to be locked.');
    } catch (ValidationException $exception) {
        expect($exception->errors()['current_password'][0])->toContain('Too many attempts');
    }

    expect(Hash::check('password', (string) $this->user->fresh()?->password))->toBeTrue();
});

it('shares the lock between the password and email forms', function (): void {
    foreach (range(1, PasswordAttempts::MAX_ATTEMPTS) as $ignored) {
        try {
            app(UpdateProfile::class)->handle($this->user, ['name' => 'Staff', 'email' => 'new@example.com', 'current_password' => 'wrong']);
        } catch (ValidationException) {
        }
    }

    app(UpdatePassword::class)->handle($this->user, [
        'current_password' => 'password',
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ]);
})->throws(ValidationException::class, 'Too many attempts');

it('invalidates remember-me cookies when the password changes', function (): void {
    $this->user->forceFill(['remember_token' => 'old-token'])->save();

    app(UpdatePassword::class)->handle($this->user, [
        'current_password' => 'password',
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ]);

    expect($this->user->fresh()?->remember_token)->not->toBe('old-token');
});

it('saves the name without a password when the stored email has capitals', function (): void {
    $this->user->forceFill(['email' => 'Staff@Example.com'])->save();

    app(UpdateProfile::class)->handle($this->user, ['name' => 'New Name', 'email' => 'staff@example.com']);

    expect($this->user->fresh()?->name)->toBe('New Name');
});
