<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Models\EconomicAgreement;
use App\Models\User;
use App\Support\AuditEntryPresenter;
use Spatie\Activitylog\Models\Activity;

/**
 * @param  array<string, mixed>  $properties
 */
function presentedEntry(AuditEvent|string $event, array $properties = [], ?User $causer = null, ?Illuminate\Database\Eloquent\Model $subject = null): Activity
{
    $entry = new Activity;
    $entry->event = $event instanceof AuditEvent ? $event->value : $event;
    $entry->description = $entry->event;
    $entry->properties = collect($properties);
    $entry->setRelation('causer', $causer);
    $entry->setRelation('subject', $subject);

    return $entry;
}

it('names the event, the user and the subject', function (): void {
    $entry = presentedEntry(
        AuditEvent::EconomicConnected,
        causer: new User(['name' => 'Ada Admin']),
        subject: new EconomicAgreement(['name' => 'Din virksomhed', 'agreement_number' => 2477189]),
    );

    expect(AuditEntryPresenter::event($entry))->toBe(AuditEvent::EconomicConnected->label())
        ->and(AuditEntryPresenter::causer($entry))->toBe('Ada Admin')
        ->and(AuditEntryPresenter::subject($entry))->toBe('Din virksomhed (2477189)');
});

it('falls back to System, a dash and the stored description', function (): void {
    $entry = presentedEntry('something_unknown');

    expect(AuditEntryPresenter::causer($entry))->toBe(__('System'))
        ->and(AuditEntryPresenter::subject($entry))->toBe('—')
        ->and(AuditEntryPresenter::event($entry))->toBe('something_unknown');
});

it('turns a setting change into old → new rows', function (): void {
    $entry = presentedEntry(AuditEvent::SecuritySettingsChanged, [
        'old' => ['require_two_factor_for_admins' => true, 'two_factor_grace_days' => 7],
        'new' => ['require_two_factor_for_admins' => false, 'two_factor_grace_days' => 0],
    ]);

    expect(AuditEntryPresenter::details($entry))->toBe([
        __('Require two-factor for administrators') => __('Yes').' → '.__('No'),
        __('Grace period (days)') => '7 → 0',
    ]);
});

it('keeps the IP address only on login entries, and never lists the correlation id', function (): void {
    $login = presentedEntry(AuditEvent::LoggedIn, ['ip' => '203.0.113.7', 'correlation_id' => 'abc']);
    $other = presentedEntry(AuditEvent::RoleCreated, ['role' => 'x', 'ip' => '203.0.113.7', 'correlation_id' => 'abc']);

    expect(AuditEntryPresenter::details($login))->toBe([__('IP address') => '203.0.113.7'])
        ->and(AuditEntryPresenter::details($other))->toBe([__('Role') => 'x'])
        ->and(AuditEntryPresenter::correlationId($other))->toBe('abc');
});

it('summarises at most three details on one line', function (): void {
    $entry = presentedEntry(AuditEvent::RolePermissionsChanged, ['a' => 1, 'b' => null, 'c' => ['x', 'y'], 'd' => 'more']);

    expect(AuditEntryPresenter::summary($entry))->toBe('a: 1 · b: — · c: ["x","y"] · …');
});

it('translates known keys and results, and shows unknown keys as stored', function (): void {
    app()->setLocale('da');
    $entry = presentedEntry(AuditEvent::EconomicConnectionTested, ['result' => 'failed', 'custom_key' => 'v']);

    expect(AuditEntryPresenter::details($entry))->toBe(['Resultat' => 'Fejlet', 'custom_key' => 'v']);
});
