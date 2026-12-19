<?php

declare(strict_types=1);

use App\Enums\AuditEvent;
use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\RawRecord;
use App\Settings\RetentionSettings;
use App\Support\Operations\TaskRuns;
use App\Support\PayloadHash;

function redactionWorld(): array
{
    $source = cdsSource();
    $batch = ImportBatch::factory()->for($source)->create();
    $payload = cdsRaw('H1699');
    $payload['hire']['passengers'][] = ['name' => 'Passenger Two', 'mobile' => '+4500000202', 'email' => 'p2@example.test'];

    $oldRecord = RawRecord::factory()->for($batch)->create(['payload' => $payload, 'payload_hash' => PayloadHash::of($payload), 'received_at' => now()->subMonths(25)]);
    $newRecord = RawRecord::factory()->for($batch)->create(['payload' => $payload, 'payload_hash' => PayloadHash::of($payload), 'received_at' => now()->subMonths(23)]);
    $oldItem = BillableItem::factory()->forSource($source)->create(['payload' => $payload, 'chauffeur_name' => 'Chauffeur One', 'service_started_at' => now()->subMonths(25)]);
    $newItem = BillableItem::factory()->forSource($source)->create(['payload' => $payload, 'chauffeur_name' => 'Chauffeur One', 'service_started_at' => now()->subMonths(23)]);

    return [$oldRecord, $newRecord, $oldItem, $newItem, $payload];
}

function redactionOn(): void
{
    app(RetentionSettings::class)->fill(['redaction_enabled' => true, 'redaction_after_months' => 24])->save();
}

it('counts what a run would redact and changes nothing on a dry run', function (): void {
    redactionOn();
    [$oldRecord, , $oldItem, , $payload] = redactionWorld();

    $this->artisan('retention:redact', ['--dry-run' => true])->assertSuccessful();

    expect($oldRecord->fresh())->payload->toEqual($payload)->redacted_at->toBeNull()
        ->and($oldItem->fresh())->chauffeur_name->toBe('Chauffeur One')->redacted_at->toBeNull()
        ->and(app(App\Actions\Retention\RedactPersonalData::class)->handle(dryRun: true))->toMatchArray(['raw_records' => 1, 'billable_items' => 1]);
});

it('redacts only names, phones and emails of hires older than the setting', function (): void {
    redactionOn();
    [$oldRecord, $newRecord, $oldItem, $newItem, $payload] = redactionWorld();
    $invoice = Invoice::factory()->draftCreated()->create(['billable_item_id' => $oldItem->id]);
    $invoiceBefore = $invoice->fresh()->getAttributes();

    $this->artisan('retention:redact')->assertSuccessful();

    $expected = $payload;
    $expected['hire']['booker'] = ['name' => '[redacted]', 'email' => '[redacted]', 'phone' => '[redacted]'];
    $expected['hire']['passengers'][0]['name'] = '[redacted]';
    $expected['hire']['passengers'][1] = ['name' => '[redacted]', 'mobile' => '[redacted]', 'email' => '[redacted]'];
    $expected['hire']['chauffeur']['name'] = '[redacted]';
    $expected['hire']['chauffeur']['phone'] = '[redacted]';

    $oldRecord->refresh();
    $oldItem->refresh();
    expect($oldRecord->payload)->toEqual($expected)
        ->and($oldRecord->redacted_at)->not->toBeNull()
        ->and($oldRecord->payload_hash)->toBe(PayloadHash::of($payload))
        ->and($oldItem->payload)->toEqual($expected)
        ->and($oldItem->chauffeur_name)->toBe('[redacted]')
        ->and($oldItem->only(['external_ref', 'amount_minor', 'pickup_address', 'dropoff_address', 'source_client_id']))
        ->toBe(['external_ref' => $oldItem->external_ref, 'amount_minor' => 42_500, 'pickup_address' => 'Copenhagen Airport, Kastrup, Denmark, 2770', 'dropoff_address' => 'Nyhavn 1, Copenhagen, Denmark, 1051', 'source_client_id' => $oldItem->source_client_id])
        ->and($newRecord->fresh()->payload)->toEqual($payload)
        ->and($newItem->fresh()->chauffeur_name)->toBe('Chauffeur One')
        ->and($invoice->fresh()->getAttributes())->toBe($invoiceBefore)
        ->and(Spatie\Activitylog\Models\Activity::query()->where('event', AuditEvent::PersonalDataRedacted->value)->count())->toBe(1)
        ->and(TaskRuns::find(TaskKey::Redaction))->last_status->toBe(TaskRunStatus::Succeeded)->last_result->toMatchArray(['raw_records' => 1, 'billable_items' => 1]);
});

it('leaves redacted rows alone on the next run', function (): void {
    redactionOn();
    redactionWorld();
    app(App\Actions\Retention\RedactPersonalData::class)->handle();

    expect(app(App\Actions\Retention\RedactPersonalData::class)->handle())->toMatchArray(['raw_records' => 0, 'billable_items' => 0]);
});

it('does nothing while redaction is off', function (): void {
    [$oldRecord, , $oldItem, , $payload] = redactionWorld();

    $this->artisan('retention:redact')->assertSuccessful();

    expect($oldRecord->fresh()->payload)->toEqual($payload)
        ->and($oldItem->fresh()->chauffeur_name)->toBe('Chauffeur One')
        ->and(TaskRuns::find(TaskKey::Redaction)?->last_status)->toBe(TaskRunStatus::Skipped);
});

it('previews another period only on a dry run', function (): void {
    redactionWorld();

    expect(app(App\Actions\Retention\RedactPersonalData::class)->handle(dryRun: true, previewMonths: 12))->toMatchArray(['raw_records' => 2, 'billable_items' => 2]);
    $this->artisan('retention:redact', ['--months' => 12])->assertFailed();
});

it('redacts a hire again after the source sends its personal data back', function (): void {
    redactionOn();
    [, , $oldItem, , $payload] = redactionWorld();
    app(App\Actions\Retention\RedactPersonalData::class)->handle();

    $oldItem->refresh()->fill(['payload' => $payload, 'chauffeur_name' => 'Chauffeur One'])->save();
    expect($oldItem->refresh()->redacted_at)->toBeNull();

    expect(app(App\Actions\Retention\RedactPersonalData::class)->handle())->toMatchArray(['billable_items' => 1])
        ->and($oldItem->refresh()->chauffeur_name)->toBe('[redacted]');
});

it('records no audit entry when a run finds nothing to redact', function (): void {
    redactionOn();

    app(App\Actions\Retention\RedactPersonalData::class)->handle();

    expect(Spatie\Activitylog\Models\Activity::query()->where('event', AuditEvent::PersonalDataRedacted->value)->count())->toBe(0);
});
