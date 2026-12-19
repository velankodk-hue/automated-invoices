<?php

declare(strict_types=1);

use App\Actions\Alerts\EvaluateAlerts;
use App\Enums\AlertCondition;
use App\Enums\AlertDelivery;
use App\Enums\BlockerType;
use App\Enums\ImportBatchStatus;
use App\Enums\Role;
use App\Enums\TaskKey;
use App\Models\Alert;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\ItemBlocker;
use App\Models\Source;
use App\Models\User;
use App\Models\UserAlertPreference;
use App\Notifications\AlertNotification;
use App\Support\Operations\TaskRuns;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    // The scheduler is alive unless a test says otherwise.
    TaskRuns::record(TaskKey::Scheduler);
});

function checkAlerts(): ?array
{
    // A fresh action each time, as each scheduled run is its own process.
    return app(EvaluateAlerts::class)->handle();
}

function alertMessages(User $user): array
{
    return $user->notifications()->reorder()->oldest()->get()->map(fn (App\Models\Notification $notification): array => $notification->data)->all();
}

/**
 * Each condition, the state that trips it and the subject it reports.
 *
 * @return array<string, array{0: AlertCondition, 1: Closure(): string}>
 */
dataset('conditions', [
    'missed import run' => [AlertCondition::MissedImportRun, fn (): string => 'source:'.Source::factory()->create(['last_import_at' => now()->subHours(27)])->id],
    'import with errors' => [AlertCondition::ImportHadErrors, fn (): string => 'batch:'.ImportBatch::factory()->completed()->create(['status' => ImportBatchStatus::CompletedWithErrors])->id],
    'checksum mismatch' => [AlertCondition::ImportHadErrors, fn (): string => 'batch:'.ImportBatch::factory()->completed()->create(['checksum_match' => false])->id],
    'connection invalid' => [AlertCondition::EconomicConnectionBroken, fn (): string => 'agreement:'.EconomicAgreement::factory()->invalid()->create(['verified_at' => now()])->id],
    'draft failed' => [AlertCondition::DraftFailed, fn (): string => 'item:'.BillableItem::factory()->failed()->create()->id],
    'unexpected VAT' => [AlertCondition::UnexpectedVat, fn (): string => 'invoice:'.Invoice::factory()->draftCreated()->create(['vat_unexpected_at' => now()])->id],
    'total mismatch' => [AlertCondition::TotalMismatch, fn (): string => 'invoice:'.Invoice::factory()->draftCreated()->create(['total_mismatch_at' => now()])->id],
    'changed after draft' => [AlertCondition::ChangedAfterDraft, fn (): string => 'item:'.BillableItem::factory()->draftCreated()->create(['changed_after_draft_at' => now()])->id],
    'possible duplicate' => [AlertCondition::PossibleDuplicateInvoice, fn (): string => 'item:'.ItemBlocker::factory()->ofType(BlockerType::PossibleDuplicateInvoice)->create()->billable_item_id],
    'queue stuck' => [AlertCondition::QueueStuck, function (): string {
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'economic', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(20)->getTimestamp(), 'created_at' => now()->subMinutes(20)->getTimestamp()]);

        return 'queue:economic';
    }],
    'failed jobs' => [AlertCondition::QueueStuck, function (): string {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'RuntimeException', 'failed_at' => now()->subHour()]);

        return 'failed_jobs';
    }],
    'scheduler not running' => [AlertCondition::SchedulerNotRunning, function (): string {
        $this->travel(11)->minutes();

        return 'scheduler';
    }],
    'import token expiring' => [AlertCondition::IngestTokenExpiring, function (): string {
        $source = cdsSource();
        User::factory()->serviceFor($source)->create()->createToken('cds', ['ingest:cds'], now()->addDays(20));

        return 'source:'.$source->id;
    }],
]);

describe('each condition', function (): void {
    it('opens once, notifies once and stays quiet on the next check', function (AlertCondition $condition, Closure $arrange): void {
        $admin = superAdmin();
        $subject = $arrange->call($this);

        checkAlerts();
        checkAlerts();

        $alert = Alert::query()->where('condition', $condition)->sole();
        expect($alert->subject_key)->toBe($subject)
            ->and($alert->resolved_at)->toBeNull()
            ->and(collect(alertMessages($admin))->where('condition', $condition->value)->pluck('kind')->all())->toBe(['opened']);
    })->with('conditions');

    it('does not fire while nothing is wrong', function (): void {
        $admin = superAdmin();
        Source::factory()->create(['last_import_at' => now()->subHours(25)]);
        BillableItem::factory()->queued()->create();
        EconomicAgreement::factory()->create(['verified_at' => now()]);

        checkAlerts();

        expect(Alert::query()->count())->toBe(0)->and(alertMessages($admin))->toBe([]);
    });

    it('waits for a source that never imported, and uses the missed-run setting', function (): void {
        superAdmin();
        Source::factory()->create(['last_import_at' => null]);
        $source = Source::factory()->create(['last_import_at' => now()->subHours(5)]);
        app(App\Settings\InvoicingSettings::class)->fill(['missed_run_alert_hours' => 4])->save();

        checkAlerts();

        expect(Alert::query()->pluck('subject_key')->all())->toBe(['source:'.$source->id]);
    });

    it('reports a source whose newest token outlives the warning window not at all', function (): void {
        superAdmin();
        $source = cdsSource();
        $service = User::factory()->serviceFor($source)->create();
        $service->createToken('old', ['ingest:cds'], now()->addDays(5));
        $service->createToken('new', ['ingest:cds'], now()->addDays(300));

        checkAlerts();

        expect(Alert::query()->count())->toBe(0);
    });
});

it('counts failed jobs in the right number', function (int $failed, string $body): void {
    $admin = superAdmin();
    foreach (range(1, $failed) as $ignored) {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'RuntimeException', 'failed_at' => now()->subHour()]);
    }

    checkAlerts();

    expect(App\Alerts\AlertMessage::render(alertMessages($admin)[0])['body'])->toBe($body);
})->with([
    'one' => [1, '1 job failed in the last 24 hours. See the failed job in Horizon.'],
    'several' => [3, '3 jobs failed in the last 24 hours. See the failed jobs in Horizon.'],
]);

describe('reminders and recovery', function (): void {
    it('reminds a lasting system condition once a day, not sooner', function (): void {
        $admin = superAdmin();
        Source::factory()->create(['last_import_at' => now()->subHours(27)]);
        checkAlerts();

        $this->travel(23)->hours();
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();
        expect(collect(alertMessages($admin))->pluck('kind')->all())->toBe(['opened']);

        $this->travel(2)->hours();
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();
        checkAlerts();
        expect(collect(alertMessages($admin))->pluck('kind')->all())->toBe(['opened', 'reminder']);
    });

    it('does not remind conditions that stay listed on their screen', function (): void {
        $admin = superAdmin();
        Invoice::factory()->draftCreated()->create(['vat_unexpected_at' => now()]);
        checkAlerts();

        $this->travel(3)->days();
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();

        expect(collect(alertMessages($admin))->pluck('kind')->all())->toBe(['opened']);
    });

    it('resolves a system condition with an all clear', function (): void {
        $admin = superAdmin();
        $source = Source::factory()->create(['last_import_at' => now()->subHours(27)]);
        checkAlerts();

        $this->travel(5)->minutes();
        TaskRuns::record(TaskKey::Scheduler);
        $source->update(['last_import_at' => now()]);
        checkAlerts();

        expect(Alert::query()->sole()->resolved_at)->not->toBeNull()
            ->and(collect(alertMessages($admin))->pluck('kind')->all())->toBe(['opened', 'resolved'])
            ->and(App\Alerts\AlertMessage::render(alertMessages($admin)[1])['title'])->toBe('Imports from '.$source->name.' are arriving again');
    });

    it('resolves a hire condition quietly and opens it again if it comes back', function (): void {
        $admin = superAdmin();
        $item = BillableItem::factory()->failed()->create();
        checkAlerts();

        $item->forceFill(['status' => App\Enums\ItemStatus::Queued])->save();
        $this->travel(5)->minutes();
        checkAlerts();
        $item->forceFill(['status' => App\Enums\ItemStatus::Failed])->save();
        $this->travel(5)->minutes();
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();

        expect(Alert::query()->whereNull('resolved_at')->count())->toBe(1)
            ->and(Alert::query()->count())->toBe(2)
            ->and(collect(alertMessages($admin))->pluck('kind')->all())->toBe(['opened', 'opened']);
    });

    it('sends the scheduler all clear once the heartbeat is back', function (): void {
        $admin = superAdmin();
        $this->travel(15)->minutes();
        checkAlerts();

        $this->travel(1)->minutes();
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();

        expect(collect(alertMessages($admin))->pluck('kind')->all())->toBe(['opened', 'resolved']);
    });
});

describe('hire alerts', function (): void {
    it('groups the hires of one check into one notification', function (): void {
        $admin = superAdmin();
        BillableItem::factory()->failed()->create(['external_ref' => 'H1']);
        BillableItem::factory()->failed()->create(['external_ref' => 'H2']);
        BillableItem::factory()->failed()->create(['external_ref' => 'H3']);

        checkAlerts();

        $messages = alertMessages($admin);
        expect($messages)->toHaveCount(1)
            ->and(App\Alerts\AlertMessage::render($messages[0]))->title->toBe('3 drafts failed')->body->toBe('Hires: H1, H2, H3')
            ->and(Alert::query()->count())->toBe(3);
    });

    it('lists ten refs and counts the rest', function (): void {
        $admin = superAdmin();
        BillableItem::factory()->failed()->count(12)->create();

        checkAlerts();

        expect(App\Alerts\AlertMessage::render(alertMessages($admin)[0])['body'])->toEndWith('and 2 more');
    });

    it('reminds once a day with one summary of every hire still open', function (): void {
        $admin = superAdmin();
        BillableItem::factory()->failed()->create(['external_ref' => 'H1']);
        checkAlerts();
        $this->travel(12)->hours();
        BillableItem::factory()->failed()->create(['external_ref' => 'H2']);
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();

        $this->travel(13)->hours();
        TaskRuns::record(TaskKey::Scheduler);
        checkAlerts();
        checkAlerts();

        $messages = alertMessages($admin);
        expect(collect($messages)->pluck('kind')->all())->toBe(['opened', 'opened', 'reminder'])
            ->and(App\Alerts\AlertMessage::render($messages[2]))->title->toBe('Still open: 2 drafts failed')->body->toBe('Hires: H1, H2');
    });
});

describe('recipients', function (): void {
    it('notifies only people holding the condition\'s permission', function (): void {
        $billing = userWithRole(Role::Billing);
        $viewer = userWithRole(Role::Viewer);
        BillableItem::factory()->failed()->create();
        Invoice::factory()->draftCreated()->create(['vat_unexpected_at' => now()]);

        checkAlerts();

        expect(collect(alertMessages($billing))->pluck('condition')->sort()->values()->all())->toBe(['draft_failed', 'unexpected_vat'])
            ->and(collect(alertMessages($viewer))->pluck('condition')->all())->toBe(['unexpected_vat']);
    });

    it('never notifies service users or deactivated people', function (): void {
        $source = cdsSource();
        $inactive = superAdmin(['is_active' => false]);
        $service = User::factory()->serviceFor($source)->create();
        Source::factory()->create(['last_import_at' => now()->subHours(30)]);

        checkAlerts();

        expect(alertMessages($inactive))->toBe([])->and(alertMessages($service))->toBe([]);
    });

    it('follows each person\'s delivery choice', function (): void {
        Notification::fake();
        $byDefault = superAdmin();
        $inApp = superAdmin();
        $off = superAdmin();
        UserAlertPreference::query()->create(['user_id' => $inApp->id, 'condition' => AlertCondition::MissedImportRun, 'delivery' => AlertDelivery::InApp]);
        UserAlertPreference::query()->create(['user_id' => $off->id, 'condition' => AlertCondition::MissedImportRun, 'delivery' => AlertDelivery::Off]);
        Source::factory()->create(['last_import_at' => now()->subHours(30)]);

        checkAlerts();

        Notification::assertSentToTimes($byDefault, AlertNotification::class, 2);
        Notification::assertSentTo($byDefault, AlertNotification::class, fn (AlertNotification $notification, array $channels): bool => $channels === ['mail']);
        Notification::assertSentToTimes($inApp, AlertNotification::class, 1);
        Notification::assertSentTo($inApp, AlertNotification::class, fn (AlertNotification $notification, array $channels): bool => $channels === ['database']);
        Notification::assertNotSentTo($off, AlertNotification::class);
    });

    it('sends hire alerts in the app only by default', function (): void {
        Notification::fake();
        $admin = superAdmin();
        BillableItem::factory()->failed()->create();

        checkAlerts();

        Notification::assertSentToTimes($admin, AlertNotification::class, 1);
    });

    it('writes the mail in the reader\'s language', function (): void {
        $danish = superAdmin(['locale' => 'da']);
        Source::factory()->create(['name' => 'CDS', 'last_import_at' => now()->subHours(30)]);
        Notification::fake();

        checkAlerts();

        Notification::assertSentTo($danish, AlertNotification::class, function (AlertNotification $notification, array $channels, User $notifiable, ?string $locale): bool {
            if ($channels !== ['mail']) {
                return false;
            }

            app()->setLocale((string) $locale);

            return $notification->toMail($notifiable)->subject === 'Ingen import fra CDS i over 26 timer';
        });
    });
});

describe('delivery', function (): void {
    it('stores and mails the alert while the queue takes nothing', function (): void {
        Queue::fake();
        $admin = superAdmin();
        Source::factory()->create(['last_import_at' => now()->subHours(30)]);

        $this->artisan('alerts:check')->assertSuccessful();

        Queue::assertNothingPushed();
        expect($admin->notifications()->count())->toBe(1)
            ->and(app('mailer')->getSymfonyTransport()->messages())->toHaveCount(1);
    });

    it('keeps the in-app notification when the mail fails', function (): void {
        $admin = superAdmin();
        Notification::extend('mail', fn (): object => new class
        {
            public function send(): never
            {
                throw new RuntimeException('SMTP down for someone@example.com');
            }
        });
        Source::factory()->create(['last_import_at' => now()->subHours(30)]);

        checkAlerts();

        expect($admin->notifications()->count())->toBe(1);
    });

    it('records each check for the dashboard', function (): void {
        superAdmin();
        BillableItem::factory()->failed()->create();

        checkAlerts();

        expect(TaskRuns::find(TaskKey::AlertsCheck)?->last_result)->toMatchArray(['opened' => 1, 'notified' => 1]);
    });
});

describe('failures', function (): void {
    it('keeps an alert open for the next check when sending it fails', function (): void {
        userWithRole(Role::Viewer);
        Invoice::factory()->draftCreated()->create(['vat_unexpected_at' => now()]);
        // Choosing the recipients fails after the alert row was written.
        Gate::before(fn (): never => throw new RuntimeException('Permissions unavailable'));

        $this->artisan('alerts:check')->assertFailed();

        expect(Alert::query()->count())->toBe(0)
            ->and(TaskRuns::find(TaskKey::AlertsCheck))->last_status->toBe(App\Enums\TaskRunStatus::Failed)->last_result->toMatchArray(['failed' => 1]);
    });

    it('skips a check while another one runs', function (): void {
        superAdmin();
        Source::factory()->create(['last_import_at' => now()->subHours(30)]);
        $lock = Cache::lock(EvaluateAlerts::LOCK, 60);
        $lock->get();

        expect(checkAlerts())->toBeNull()->and(Alert::query()->count())->toBe(0);

        $lock->release();
        expect(checkAlerts())->toMatchArray(['opened' => 1]);
    });
});

describe('links', function (): void {
    it('stores paths, and mails the app\'s own address', function (): void {
        config(['app.url' => 'https://invoices.example.test']);
        $admin = superAdmin();
        BillableItem::factory()->failed()->create(['external_ref' => 'H[1](https://evil.test)']);

        checkAlerts();

        $data = alertMessages($admin)[0];
        $mail = new AlertNotification($data)->toMail($admin);

        expect($data['url'])->toBe('/hires?status=failed')
            ->and($mail->actionUrl)->toBe('https://invoices.example.test/hires?status=failed')
            ->and($mail->introLines[1])->toBe('Hires: H\[1\]\(https://evil.test\)');
    });
});
