<?php

declare(strict_types=1);

use App\Enums\ImportBatchStatus;
use App\Enums\RawRecordReason;
use App\Enums\RawRecordStatus;
use App\Enums\Role;
use App\Enums\TripScope;
use App\Livewire\Pages\Imports;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use Livewire\Livewire;

const IMPORTS_FIXTURE = __DIR__.'/../../Fixtures/cds/records.json';

beforeEach(function (): void {
    $this->source = cdsSource();
});

function replayFixture(): ImportBatch
{
    test()->artisan('ingest:replay', ['file' => IMPORTS_FIXTURE])->assertSuccessful();

    return ImportBatch::query()->latest('id')->firstOrFail();
}

it('needs items.view', function (): void {
    $this->actingAs(userWithRole(Role::Viewer))->get(route('imports'))->assertOk();

    Livewire::actingAs(App\Models\User::factory()->create())->test(Imports::class)->assertForbidden();
});

it('lists batches with their counts and checksum', function (): void {
    replayFixture();

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class)
        ->assertSee(__('Completed'))
        ->assertSeeInOrder(['5', '4', '0', '0', '0', '0', '1'])
        ->assertSee('✓');
});

it('pages the batches 25 at a time and filters by status', function (): void {
    ImportBatch::factory()->count(26)->create(['source_id' => $this->source->id, 'status' => ImportBatchStatus::Completed]);
    ImportBatch::factory()->create(['source_id' => $this->source->id, 'status' => ImportBatchStatus::Failed]);

    $component = Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class);

    expect($component->instance()->batches()->total())->toBe(27)
        ->and($component->instance()->batches()->count())->toBe(25);

    $component->set('statusFilter', ImportBatchStatus::Failed->value);

    expect($component->instance()->batches()->total())->toBe(1);
});

it('opens a batch from an upper-case ulid in the url and shows its records', function (): void {
    $batch = replayFixture();

    Livewire::withQueryParams(['batch' => strtoupper($batch->ulid)])
        ->actingAs(userWithRole(Role::Viewer))
        ->test(Imports::class)
        ->assertSet('showSheet', true)
        ->assertSet('selectedBatch', $batch->ulid)
        ->assertSee('H1727')
        ->assertSee(RawRecordReason::StatusNotImportable->label())
        ->assertSee(__('Filtered out'));
});

it('ignores an unknown batch in the url', function (): void {
    Livewire::withQueryParams(['batch' => '01JZZZZZZZZZZZZZZZZZZZZZZZ'])
        ->actingAs(userWithRole(Role::Viewer))
        ->test(Imports::class)
        ->assertSet('showSheet', false)
        ->assertSet('selectedBatch', '');
});

it('transforms a rejected record again only for items.edit', function (): void {
    $batch = replayFixture();
    $record = RawRecord::query()->where('external_ref', 'H1727')->sole();

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class)
        ->call('openBatch', $batch->ulid)
        ->assertDontSee(__('Transform again'))
        ->call('retransform', $record->id)
        ->assertForbidden();

    $this->source->forceFill(['importable_statuses' => [...$this->source->importable_statuses, 'Not Started']])->save();

    Livewire::actingAs(userWithRole(Role::Billing))->test(Imports::class)
        ->call('openBatch', $batch->ulid)
        ->assertSee(__('Transform again'))
        ->call('retransform', $record->id);

    expect($record->fresh()->status)->toBe(RawRecordStatus::Transformed);
});

it('escapes errors from the source', function (): void {
    $batch = replayFixture();
    RawRecord::query()->where('external_ref', 'H1727')->update(['errors' => json_encode([['field' => 'x', 'message' => '<script>alert(1)</script>']])]);

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class)
        ->call('openBatch', $batch->ulid)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;', false);
});

it('shows a run with nothing new as 0 records', function (): void {
    $runId = (string) Illuminate\Support\Str::uuid();
    app(App\Ingestion\IngestPipeline::class)->finishEmpty($this->source, App\Models\User::factory()->create(), new App\Ingestion\Data\RunData($runId, 0, 0));
    $batch = ImportBatch::query()->sole();

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class)
        ->assertSee(__('0 records'))
        ->assertSee(__('Completed'))
        ->call('openBatch', $batch->ulid)
        ->assertSee(__('Nothing new in the window: the run sent 0 records.'));
});

it('shows a batch without a window (ingest:replay) as empty, and its sheet still opens', function (): void {
    $batch = replayFixture();

    expect($batch->window_start)->toBeNull()
        ->and(Imports::windowLabel($batch))->toBe(App\Support\Format::EMPTY);

    $component = Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class);

    expect($component->html())->toMatch('/<td[^>]*>\s*'.App\Support\Format::EMPTY.'\s*<\/td>/u');

    $component->call('openBatch', $batch->ulid)
        ->assertSet('showSheet', true)
        ->assertSee('H1699')
        ->assertSee('H1727');

    expect($component->html())->toMatch('/'.__('Window').'<\/dt>\s*<dd[^>]*>'.App\Support\Format::EMPTY.'<\/dd>/u');
});

it('shows a batch\'s window in the table and the sheet', function (): void {
    $batch = ImportBatch::factory()->create(['source_id' => $this->source->id, 'window_start' => '2026-11-30', 'window_end' => '2026-12-14']);

    $component = Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class)->call('openBatch', $batch->ulid);

    expect(substr_count($component->html(), '30.11.26 – 14.12.26'))->toBe(2);
});

it('shows each record\'s hire scope in the batch sheet, or pending until it is resolved', function (): void {
    $batch = ImportBatch::factory()->create();
    $domestic = BillableItem::factory()->create(['source_id' => $batch->source_id, 'trip_scope' => TripScope::Domestic, 'trip_scope_resolved_at' => now()]);
    $pending = BillableItem::factory()->withoutTripScope()->create(['source_id' => $batch->source_id]);
    RawRecord::factory()->for($batch)->create(['external_ref' => 'H1', 'status' => RawRecordStatus::Transformed, 'billable_item_id' => $domestic->id]);
    RawRecord::factory()->for($batch)->create(['external_ref' => 'H2', 'status' => RawRecordStatus::Transformed, 'billable_item_id' => $pending->id]);

    Livewire::actingAs(userWithRole(Role::Viewer))->test(Imports::class)
        ->call('openBatch', $batch->ulid)
        ->assertSeeInOrder(['H1', 'DK', 'H2', 'Pending']);
});
