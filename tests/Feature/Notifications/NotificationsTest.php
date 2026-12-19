<?php

declare(strict_types=1);

use App\Alerts\AlertMessage;
use App\Enums\AlertCondition;
use App\Enums\AlertDelivery;
use App\Enums\AlertKind;
use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Livewire\Navigation\NotificationBell;
use App\Livewire\Pages\Account;
use App\Livewire\Pages\Notifications;
use App\Models\User;
use App\Models\UserAlertPreference;
use App\Notifications\AlertNotification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function notifyDraftsFailed(User $user, array $refs = ['H1']): void
{
    $user->notifyNow(new AlertNotification(AlertMessage::build(AlertCondition::DraftFailed, AlertKind::Opened, array_map(fn (string $ref): array => ['ref' => $ref], $refs))), ['database']);
}

describe('the bell', function (): void {
    it('counts unread notifications and lists the latest when opened', function (): void {
        $user = superAdmin();
        notifyDraftsFailed($user, ['H1']);
        notifyDraftsFailed($user, ['H2', 'H3']);
        notifyDraftsFailed(superAdmin());

        Livewire::actingAs($user)->test(NotificationBell::class)
            ->assertSee('2 unread notifications')
            ->assertDontSee('Hires: H2, H3')
            ->call('toggle')
            ->assertSeeInOrder(['2 drafts failed', 'Hires: H2, H3', '1 draft failed', 'Hires: H1']);
    });

    it('marks everything read', function (): void {
        $user = superAdmin();
        notifyDraftsFailed($user);
        notifyDraftsFailed($user);

        Livewire::actingAs($user)->test(NotificationBell::class)
            ->call('markAllRead')
            ->assertDispatched('notifications-changed');

        expect($user->unreadNotifications()->count())->toBe(0);
    });

    it('opens a notification\'s list and marks only that one read', function (): void {
        $user = superAdmin();
        notifyDraftsFailed($user);
        notifyDraftsFailed($user);
        $first = $user->notifications()->reorder()->oldest()->firstOrFail();

        Livewire::actingAs($user)->test(NotificationBell::class)
            ->call('openNotification', $first->id)
            ->assertRedirect(route('hires', ['status' => 'failed'], false));

        expect($first->fresh()->read_at)->not->toBeNull()
            ->and($user->unreadNotifications()->count())->toBe(1);
    });

    it('cannot open or read someone else\'s notification', function (): void {
        $user = superAdmin();
        $other = superAdmin();
        notifyDraftsFailed($other);
        $theirs = $other->notifications()->firstOrFail();

        Livewire::actingAs($user)->test(NotificationBell::class)
            ->call('openNotification', $theirs->id)
            ->assertNoRedirect();

        expect($theirs->fresh()->read_at)->toBeNull();
    });
});

describe('the notifications page', function (): void {
    it('lists the reader\'s notifications in their language, and filters unread ones', function (): void {
        $user = superAdmin(['locale' => 'da']);
        notifyDraftsFailed($user, ['H1']);
        notifyDraftsFailed($user, ['H2', 'H3']);
        $user->notifications()->reorder()->oldest()->firstOrFail()->markAsRead();

        $this->actingAs($user)->get(route('notifications'))->assertOk()->assertSee('1 kladde fejlede')->assertSee('2 kladder fejlede');

        Livewire::actingAs($user)->test(Notifications::class)
            ->set('unreadOnly', true)
            ->assertSee('Ture: H2, H3')
            ->assertDontSee('Ture: H1');
    });
});

describe('notification settings', function (): void {
    it('offers only the alerts the reader\'s role receives', function (): void {
        Livewire::actingAs(userWithRole(Role::Viewer))->test(Account::class, ['tab' => 'notifications'])
            ->assertSee('Unexpected VAT on a draft')
            ->assertDontSee('Scheduler not running')
            ->assertDontSee('Draft failed');
    });

    it('stores a choice that differs from the default and records it', function (): void {
        $user = superAdmin();

        Livewire::actingAs($user)->test(Account::class, ['tab' => 'notifications'])
            ->set('deliveries.missed_import_run', AlertDelivery::Off->value)
            ->set('deliveries.draft_failed', AlertDelivery::InApp->value)
            ->call('saveNotifications')
            ->assertHasNoErrors();

        expect(UserAlertPreference::query()->where('user_id', $user->id)->get()->mapWithKeys(fn (UserAlertPreference $row): array => [$row->condition->value => $row->delivery])->all())
            ->toBe(['missed_import_run' => AlertDelivery::Off])
            ->and(Activity::query()->where('event', AuditEvent::AlertPreferencesChanged->value)->sole()->properties->all())
            ->toMatchArray(['missed_import_run' => 'in_app_and_mail → off']);
    });

    it('refuses a condition the reader does not receive', function (): void {
        $viewer = userWithRole(Role::Viewer);

        expect(fn () => app(App\Actions\Alerts\UpdateAlertPreferences::class)->handle($viewer, ['scheduler_not_running' => 'in_app']))
            ->toThrow(Illuminate\Validation\ValidationException::class)
            ->and(UserAlertPreference::query()->count())->toBe(0);
    });

    it('refuses an unknown delivery', function (): void {
        Livewire::actingAs(superAdmin())->test(Account::class, ['tab' => 'notifications'])
            ->set('deliveries.missed_import_run', 'sms')
            ->call('saveNotifications')
            ->assertHasErrors();

        expect(UserAlertPreference::query()->count())->toBe(0);
    });
});
