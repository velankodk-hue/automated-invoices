<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Pages\Settings;
use App\Livewire\Settings\Sources;
use App\Models\Source;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->source = cdsSource();
});

function auditEvents(): array
{
    return Activity::query()->orderBy('id')->pluck('event')->all();
}

it('is only for users who manage sources', function (): void {
    Livewire::actingAs(userWithRole(Role::Billing))->test(Sources::class)->assertForbidden();

    Livewire::actingAs(superAdmin())->test(Settings::class, ['tab' => 'sources'])
        ->assertSeeLivewire(Sources::class);
});

it('saves the settings and audits the changes', function (): void {
    Livewire::actingAs(superAdmin())->test(Sources::class)
        ->assertSet('cutOverDate', '2026-11-01')
        ->set('importWindowDays', '30')
        ->set('defaultCurrency', 'dkk')
        ->set('importableStatuses', ['No Show', 'Hire Complete'])
        ->call('save')
        ->assertHasNoErrors();

    $source = $this->source->fresh();

    expect($source->import_window_days)->toBe(30)
        ->and($source->default_currency)->toBe('DKK')
        ->and($source->importable_statuses)->toBe(['Hire Complete', 'No Show'])
        ->and(auditEvents())->toBe([AuditEvent::SourceSettingsChanged->value]);
});

it('validates the fields', function (): void {
    Livewire::actingAs(superAdmin())->test(Sources::class)
        ->set('importWindowDays', '91')
        ->set('importableStatuses', ['Not Started'])
        ->set('cutOverDate', '')
        ->call('save')
        ->assertHasErrors(['import_window_days', 'importable_statuses.0', 'cut_over_date']);
});

it('sets the cut-over to the first of this or next month', function (): void {
    $this->travelTo(now('Europe/Copenhagen')->setDate(2026, 12, 31)->setTime(23, 30));

    Livewire::actingAs(superAdmin())->test(Sources::class)
        ->call('setCutOver', 'this')->assertSet('cutOverDate', '2026-12-01')
        ->call('setCutOver', 'next')->assertSet('cutOverDate', '2027-01-01');
});

it('warns, asks for the password and audits before moving the cut-over earlier', function (): void {
    $component = Livewire::actingAs(superAdmin())->test(Sources::class)
        ->set('cutOverDate', '2026-10-01')
        ->call('save')
        ->assertSet('showEarlierCutOverWarning', true);

    expect($this->source->fresh()->cut_over_date->toDateString())->toBe('2026-11-01');

    $component->call('acknowledgeEarlierCutOver')
        ->assertSet('showPasswordConfirmation', true);

    expect($this->source->fresh()->cut_over_date->toDateString())->toBe('2026-11-01');

    $component->set('confirmablePassword', 'password')
        ->call('submitPasswordConfirmation')
        ->assertHasNoErrors();

    expect($this->source->fresh()->cut_over_date->toDateString())->toBe('2026-10-01')
        ->and(auditEvents())->toContain(AuditEvent::SourceCutOverMovedEarlier->value);
});

it('moves the cut-over later without a warning', function (): void {
    Livewire::actingAs(superAdmin())->test(Sources::class)
        ->set('cutOverDate', '2026-12-01')
        ->call('save')
        ->assertSet('showEarlierCutOverWarning', false)
        ->assertSet('showPasswordConfirmation', false);

    expect($this->source->fresh()->cut_over_date->toDateString())->toBe('2026-12-01');
});

it('asks for the password before deactivating and audits it', function (): void {
    $component = Livewire::actingAs(superAdmin())->test(Sources::class)
        ->set('isActive', false)
        ->call('save')
        ->assertSet('showPasswordConfirmation', true);

    expect($this->source->fresh()->is_active)->toBeTrue();

    $component->set('confirmablePassword', 'password')->call('submitPasswordConfirmation');

    expect($this->source->fresh()->is_active)->toBeFalse()
        ->and(auditEvents())->toContain(AuditEvent::SourceDeactivated->value);
});

it('shows a new token once and forgets it when the modal closes', function (): void {
    confirmPasswordInSession();

    $component = Livewire::actingAs(superAdmin())->test(Sources::class)
        ->call('openCreateToken')
        ->assertSet('showCreateToken', true)
        ->set('tokenName', 'Cloud task')
        ->call('createToken')
        ->assertSet('showNewToken', true);

    $plain = $component->get('newToken');
    expect($plain)->toBeString()->toContain('|');
    $component->assertSee($plain);

    $component->call('closeNewToken')
        ->assertSet('newToken', null)
        ->assertDontSee($plain)
        ->assertSee('Cloud task');

    expect(json_encode($component->snapshot))->not->toContain($plain)
        ->and(PersonalAccessToken::query()->sole()->abilities)->toBe(['ingest:cds'])
        ->and(auditEvents())->toContain(AuditEvent::IngestTokenCreated->value);
});

it('asks for the password before creating a token', function (): void {
    Livewire::actingAs(superAdmin())->test(Sources::class)
        ->call('openCreateToken')
        ->assertSet('showPasswordConfirmation', true)
        ->assertSet('showCreateToken', false)
        ->call('createToken')
        ->assertStatus(423);

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('revokes a token after the password step-up', function (): void {
    $admin = superAdmin();
    app(App\Actions\Ingest\CreateIngestToken::class)->handle($admin, $this->source, 'Old');
    $token = PersonalAccessToken::query()->sole();

    Livewire::actingAs($admin)->test(Sources::class)
        ->call('askRevoke', $token->id)
        ->assertSet('showPasswordConfirmation', true)
        ->set('confirmablePassword', 'password')
        ->call('submitPasswordConfirmation')
        ->assertSet('showRevokeToken', true)
        ->call('revoke');

    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(auditEvents())->toContain(AuditEvent::IngestTokenRevoked->value);
});

it('does not revoke another source\'s token', function (): void {
    $admin = superAdmin();
    $other = Source::factory()->create(['key' => 'other', 'name' => 'Alpha']);
    app(App\Actions\Ingest\CreateIngestToken::class)->handle($admin, $other, 'Other');
    confirmPasswordInSession();

    Livewire::withQueryParams(['source' => 'cds'])->actingAs($admin)->test(Sources::class)
        ->assertSet('sourceKey', 'cds')
        ->call('askRevoke', PersonalAccessToken::query()->sole()->id)
        ->call('revoke');

    expect(PersonalAccessToken::query()->count())->toBe(1);
});
