<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Settings\DataRetention;
use App\Settings\RetentionSettings;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

it('saves the periods and records who changed them', function (): void {
    Livewire::actingAs(superAdmin())->test(DataRetention::class)
        ->set('apiLogsDays', '365')
        ->set('failedJobsEnabled', false)
        ->call('save')
        ->assertHasNoErrors();

    $settings = app(RetentionSettings::class)->refresh();
    expect($settings->api_logs_days)->toBe(365)
        ->and($settings->failed_jobs_enabled)->toBeFalse()
        ->and(Activity::query()->where('event', AuditEvent::RetentionSettingsChanged->value)->count())->toBe(1);
});

it('refuses periods outside the allowed range', function (string $field, string $value): void {
    Livewire::actingAs(superAdmin())->test(DataRetention::class)
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors();

    expect(app(RetentionSettings::class)->refresh())->api_logs_days->toBe(180)->redaction_after_months->toBe(24);
})->with([
    'too few API log days' => ['apiLogsDays', '29'],
    'empty' => ['apiLogsDays', ''],
    'too many redaction months' => ['redactionAfterMonths', '121'],
]);

it('asks for the password before switching redaction on', function (): void {
    Livewire::actingAs(superAdmin())->test(DataRetention::class)
        ->set('redactionEnabled', true)
        ->call('save')
        ->assertSet('showPasswordConfirmation', true);

    expect(app(RetentionSettings::class)->refresh()->redaction_enabled)->toBeFalse();
});

it('switches redaction on once the password is confirmed', function (): void {
    confirmPasswordInSession();

    Livewire::actingAs(superAdmin())->test(DataRetention::class)
        ->set('redactionEnabled', true)
        ->call('save');

    expect(app(RetentionSettings::class)->refresh()->redaction_enabled)->toBeTrue();
});

it('is for people who manage settings', function (): void {
    Livewire::actingAs(userWithRole(Role::Billing))->test(DataRetention::class)->assertForbidden();
});
