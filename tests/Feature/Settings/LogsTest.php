<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Livewire\Pages\Settings;
use App\Livewire\Settings\ActivityLog;
use App\Livewire\Settings\ApiLogs;
use App\Models\ApiLog;
use App\Models\EconomicAgreement;
use App\Support\Audit;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function auditEntry(AuditEvent $event, ?App\Models\User $causer = null, array $properties = [], ?Illuminate\Database\Eloquent\Model $subject = null): Activity
{
    Audit::record($event, $subject, $properties, $causer);

    return Activity::query()->latest('id')->firstOrFail();
}

it('shows the API calls and the activity as two Logs sub-tabs', function (): void {
    Livewire::actingAs(superAdmin())->test(Settings::class, ['tab' => 'logs'])
        ->assertSet('logSection', 'api')
        ->assertSeeLivewire(ApiLogs::class)
        ->set('logSection', 'activity')
        ->assertSeeLivewire(ActivityLog::class)
        ->set('logSection', 'nonsense')
        ->assertSet('logSection', 'api');
});

describe('activity', function (): void {
    it('lists entries with time, user, event, subject and details', function (): void {
        $admin = superAdmin(['name' => 'Ada Admin']);
        $agreement = EconomicAgreement::factory()->create(['name' => 'Din virksomhed', 'agreement_number' => 2477189]);
        auditEntry(AuditEvent::EconomicConnected, $admin, ['agreement_number' => 2477189], $agreement);

        Livewire::actingAs($admin)->test(ActivityLog::class)
            ->assertSee('Ada Admin')
            ->assertSee(AuditEvent::EconomicConnected->label())
            ->assertSee('Din virksomhed (2477189)')
            ->assertSee(__('Agreement number').': 2477189');
    });

    it('filters by user, event and date', function (): void {
        $this->freezeTime();
        $first = superAdmin(['name' => 'First Admin']);
        $second = superAdmin(['name' => 'Second Admin']);
        auditEntry(AuditEvent::RoleCreated, $first, ['role' => 'first-role']);
        auditEntry(AuditEvent::RoleDeleted, $second, ['role' => 'second-role']);
        $old = auditEntry(AuditEvent::RoleCreated, $second, ['role' => 'old-role']);
        $old->forceFill(['created_at' => now()->subDays(10)])->save();

        $component = Livewire::actingAs($first)->test(ActivityLog::class);

        $component->set('userFilter', (string) $first->id)
            ->assertSee('first-role')->assertDontSee('second-role')->assertDontSee('old-role')
            ->set('userFilter', '')
            ->set('eventFilter', AuditEvent::RoleDeleted->value)
            ->assertSee('second-role')->assertDontSee('first-role')
            ->set('eventFilter', '')
            ->set('to', now()->subDays(5)->format('Y-m-d'))
            ->assertSee('old-role')->assertDontSee('first-role')
            ->set('to', '')
            ->set('from', now()->format('Y-m-d'))
            ->assertSee('first-role')->assertDontSee('old-role');
    });

    it('shows IP addresses only on login entries', function (): void {
        $admin = superAdmin();
        auditEntry(AuditEvent::LoggedIn, $admin, ['ip' => '203.0.113.7'], $admin);
        auditEntry(AuditEvent::RoleCreated, $admin, ['role' => 'x', 'ip' => '198.51.100.9']);

        Livewire::actingAs($admin)->test(ActivityLog::class)
            ->assertSee('203.0.113.7')
            ->assertDontSee('198.51.100.9');
    });

    it('shows old and new values in the detail sheet', function (): void {
        $admin = superAdmin();
        $entry = auditEntry(AuditEvent::InvoicingSettingsChanged, $admin, [
            'old' => ['default_layout_number' => null, 'merchant_charge_rate_bps' => 400],
            'new' => ['default_layout_number' => 21, 'merchant_charge_rate_bps' => 250],
        ]);

        Livewire::actingAs($admin)->test(ActivityLog::class)
            ->call('openEntry', $entry->id)
            ->assertSet('showSheet', true)
            ->assertSee(__('Merchant charge rate (basis points)'))
            ->assertSee('400 → 250')
            ->assertSee('— → 21');
    });

    it('links an entry that called e-conomic to exactly its API calls', function (): void {
        $admin = superAdmin();
        $correlationId = fake()->uuid();
        ApiLog::factory()->create(['correlation_id' => $correlationId, 'endpoint' => '/self?mine']);
        ApiLog::factory()->create(['endpoint' => '/layouts?other']);
        $entry = auditEntry(AuditEvent::EconomicConnectionTested, $admin, ['result' => 'ok', 'correlation_id' => $correlationId]);

        Livewire::actingAs($admin)->test(ActivityLog::class)
            ->call('openEntry', $entry->id)
            ->assertSee(__('View API calls'))
            ->assertSeeHtml(e(route('settings', ['tab' => 'logs', 'logs' => 'api', 'correlation' => $correlationId])));

        Livewire::withQueryParams(['correlation' => $correlationId])
            ->actingAs($admin)
            ->test(ApiLogs::class)
            ->assertSee('/self?mine')
            ->assertDontSee('/layouts?other')
            ->assertSee(__('Show all calls'))
            ->set('correlationFilter', '')
            ->assertSee('/layouts?other');
    });

    it('has no API call link for entries that made no call', function (): void {
        $admin = superAdmin();
        $entry = auditEntry(AuditEvent::EconomicDisconnected, $admin, ['agreement_number' => 1]);

        Livewire::actingAs($admin)->test(ActivityLog::class)
            ->call('openEntry', $entry->id)
            ->assertDontSee(__('View API calls'));
    });

    it('keeps its user filter apart from the Users tab', function (): void {
        $admin = superAdmin();
        $other = userWithRole(App\Enums\Role::Billing);

        Livewire::withQueryParams(['tab' => 'users', 'activity_user' => (string) $other->id])
            ->actingAs($admin)
            ->test(App\Livewire\Settings\Users::class)
            ->assertSet('showSheet', false);

        Livewire::withQueryParams(['activity_user' => (string) $other->id])
            ->actingAs($admin)
            ->test(ActivityLog::class)
            ->assertSet('userFilter', (string) $other->id);
    });

    it('ignores an entry id from another log', function (): void {
        activity('default')->log('something else');

        Livewire::actingAs(superAdmin())->test(ActivityLog::class)
            ->call('openEntry', Activity::query()->latest('id')->value('id'))
            ->assertSet('showSheet', false);
    });
});

describe('API calls', function (): void {
    it('shows who made each call, and System for jobs and commands', function (): void {
        $admin = superAdmin(['name' => 'Ada Admin']);
        ApiLog::factory()->create(['user_id' => $admin->id]);
        ApiLog::factory()->create(['user_id' => null]);

        Livewire::actingAs($admin)->test(ApiLogs::class)
            ->assertSee(__('User'))
            ->assertSee('Ada Admin')
            ->assertSee(__('System'));
    });

    it('links a call back to the activity entry of the same action', function (): void {
        $admin = superAdmin();
        $correlationId = fake()->uuid();
        $log = ApiLog::factory()->create(['correlation_id' => $correlationId, 'user_id' => $admin->id]);
        $entry = auditEntry(AuditEvent::EconomicConnectionTested, $admin, ['correlation_id' => $correlationId]);

        Livewire::actingAs($admin)->test(ApiLogs::class)
            ->call('openLog', $log->id)
            ->assertSee(__('Open the activity entry'))
            ->assertSeeHtml(e(route('settings', ['tab' => 'logs', 'logs' => 'activity', 'entry' => $entry->id])));
    });

    it('ignores a correlation filter that is not an id', function (): void {
        ApiLog::factory()->create(['endpoint' => '/self?visible']);

        Livewire::withQueryParams(['correlation' => "' OR 1=1"])
            ->actingAs(superAdmin())
            ->test(ApiLogs::class)
            ->assertSet('correlationFilter', '')
            ->assertSee('/self?visible');
    });
});
