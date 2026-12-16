<?php

declare(strict_types=1);

use App\Actions\Invoicing\CreateDraftsNow;
use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Jobs\CreateDraftInvoiceJob;
use App\Jobs\QueueDraftsJob;
use App\Models\BillableItem;
use App\Settings\InvoicingSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Queue::fake([CreateDraftInvoiceJob::class]);
});

function switchDrafts(bool $on): void
{
    $settings = app(InvoicingSettings::class);
    $settings->auto_create_drafts = $on;
    $settings->save();
}

function queueHire(BillableItem $item): BillableItem
{
    app(BlockerEngine::class)->evaluate([$item->id]);

    $item->refresh();
    expect($item->status)->toBe(ItemStatus::Queued);

    return $item;
}

it('starts off', function (): void {
    expect(app(InvoicingSettings::class)->auto_create_drafts)->toBeFalse();
});

it('creates no draft job when a hire is queued while the switch is off', function (): void {
    queueHire(readyHire());

    Queue::assertNotPushed(CreateDraftInvoiceJob::class);
});

it('creates a draft job when a hire is queued while the switch is on', function (): void {
    switchDrafts(true);
    $item = queueHire(readyHire());

    Queue::assertPushed(CreateDraftInvoiceJob::class, fn (CreateDraftInvoiceJob $job): bool => $job->itemId === $item->id && ! $job->manual);
});

it('queues drafts for the hires already queued when the switch goes on', function (): void {
    $first = queueHire(readyHire());
    $second = queueHire(readyHire());
    readyHire(['amount_minor' => null]);

    (new QueueDraftsJob)->handle(app(InvoicingSettings::class));
    Queue::assertNotPushed(CreateDraftInvoiceJob::class);

    switchDrafts(true);
    (new QueueDraftsJob)->handle(app(InvoicingSettings::class));

    Queue::assertPushed(CreateDraftInvoiceJob::class, 2);
    Queue::assertPushed(CreateDraftInvoiceJob::class, fn (CreateDraftInvoiceJob $job): bool => in_array($job->itemId, [$first->id, $second->id], true));
});

it('resumes a hire stuck in creating_draft at night, even with the switch off', function (): void {
    $stuck = queueHire(readyHire());
    $stuck->transitionTo(ItemStatus::CreatingDraft);
    DB::table('billable_items')->where('id', $stuck->id)->update(['updated_at' => now()->subHour()]);
    $recent = queueHire(readyHire());
    $recent->transitionTo(ItemStatus::CreatingDraft);

    new QueueDraftsJob(includeStuck: true)->handle(app(InvoicingSettings::class));

    Queue::assertPushed(CreateDraftInvoiceJob::class, 1);
    Queue::assertPushed(CreateDraftInvoiceJob::class, fn (CreateDraftInvoiceJob $job): bool => $job->itemId === $stuck->id);
});

describe('Create drafts now', function (): void {
    it('queues a manual draft job for each selected queued hire and audits it', function (): void {
        $item = queueHire(readyHire());
        $other = queueHire(readyHire());
        $blocked = readyHire(['amount_minor' => null]);
        $actor = userWithRole(Role::Billing);

        expect(app(CreateDraftsNow::class)->handle($actor, [$item->id, $blocked->id]))->toBe(1);

        Queue::assertPushed(CreateDraftInvoiceJob::class, 1);
        Queue::assertPushed(CreateDraftInvoiceJob::class, fn (CreateDraftInvoiceJob $job): bool => $job->itemId === $item->id && $job->manual);

        $audit = Activity::query()->where('event', AuditEvent::DraftsRequested->value)->sole();

        expect($audit->causer_id)->toBe($actor->id)
            ->and($audit->properties->get('hires'))->toBe([$item->external_ref])
            ->and($other->refresh()->status)->toBe(ItemStatus::Queued);
    });

    it('queues every queued hire when none are selected', function (): void {
        queueHire(readyHire());
        queueHire(readyHire());

        expect(app(CreateDraftsNow::class)->handle(userWithRole(Role::Billing)))->toBe(2);
        Queue::assertPushed(CreateDraftInvoiceJob::class, 2);
    });

    it('needs invoices.retry', function (): void {
        $item = queueHire(readyHire());

        expect(fn () => app(CreateDraftsNow::class)->handle(userWithRole(Role::Viewer), [$item->id]))->toThrow(AuthorizationException::class);
        Queue::assertNotPushed(CreateDraftInvoiceJob::class);
    });

    it('is offered on the Hires list while the switch is off, and the queued hire says paused', function (): void {
        $item = queueHire(readyHire());

        Livewire\Livewire::actingAs(userWithRole(Role::Billing))->test(App\Livewire\Pages\Hires::class, ['status' => 'queued'])
            ->assertSee(__('Queued (drafts paused)'))
            ->call('createDrafts', true)
            ->assertDispatched('toast');

        Queue::assertPushed(CreateDraftInvoiceJob::class, fn (CreateDraftInvoiceJob $job): bool => $job->itemId === $item->id && $job->manual);
    });
});
