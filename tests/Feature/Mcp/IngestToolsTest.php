<?php

declare(strict_types=1);

use App\Enums\ImportBatchStatus;
use App\Mcp\Servers\IngestServer;
use App\Mcp\Tools\FinishRun;
use App\Mcp\Tools\GetSyncState;
use App\Mcp\Tools\SubmitRecords;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\RawRecord;
use App\Models\Source;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Europe/Copenhagen'));
    Sleep::fake(syncWithCarbon: true);
    $this->source = cdsSource();
    $this->serviceUser = User::factory()->serviceFor($this->source)->create();
    Sanctum::actingAs($this->serviceUser, ['ingest:cds']);
});

/**
 * @return array<string, mixed>
 */
function structuredContent(TestResponse $response): array
{
    $content = [];
    $response->assertStructuredContent(function (AssertableJson $json) use (&$content): void {
        $content = $json->toArray();
        $json->etc();
    });

    return $content;
}

/**
 * @param  list<array<string, mixed>>  $raws
 * @param  array<string, mixed>  $run
 * @return array<string, mixed>
 */
function submitArguments(array $raws, array $run = []): array
{
    $total = array_sum(array_map(static fn (array $raw): float => (float) ($raw['report_row']['fullRevenueIncTax'] ?? 0), $raws));

    return [
        'source' => 'cds',
        'run' => [
            'run_id' => (string) Str::uuid(),
            'batch_index' => 1,
            'batch_count' => 1,
            'window_start' => '2026-11-30',
            'window_end' => '2026-12-14',
            'declared_row_count' => count($raws),
            'declared_total' => number_format($total, 2, '.', ''),
            ...$run,
        ],
        'records' => array_map(static fn (array $raw): array => ['external_ref' => $raw['hire']['hire_ref'], 'raw' => $raw], $raws),
    ];
}

describe('access', function (): void {
    it('refuses a token for another source', function (): void {
        $other = Source::factory()->create(['key' => 'other']);
        Sanctum::actingAs(User::factory()->serviceFor($other)->create(), ['ingest:other']);

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])->assertHasErrors(['This token may not ingest for source "cds".']);
    });

    it('refuses the source\'s service user without the ability', function (): void {
        Sanctum::actingAs($this->serviceUser, ['ingest:other']);

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])->assertHasErrors(['may not ingest']);
    });

    it('refuses a token with the ability that belongs to another user', function (): void {
        Sanctum::actingAs(superAdmin(), ['ingest:cds']);

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])->assertHasErrors(['may not ingest']);
    });

    it('answers an unknown source like a forbidden one', function (): void {
        IngestServer::tool(GetSyncState::class, ['source' => 'nope'])->assertHasErrors(['This token may not ingest for source "nope".']);
    });

    it('refuses an inactive source, but still lets a run finish', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();
        $this->source->update(['is_active' => false]);

        IngestServer::tool(SubmitRecords::class, submitArguments([cdsRaw('H1723')]))->assertHasErrors(['is not active']);
        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])->assertOk();
    });
});

describe('get_sync_state', function (): void {
    it('returns the window, the statuses and the known refs with their amounts', function (): void {
        IngestServer::tool(SubmitRecords::class, submitArguments([cdsRaw('H1720'), cdsRaw('H1723')]))->assertOk();

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])
            ->assertOk()
            ->assertStructuredContent([
                'schema_version' => '3',
                'source' => 'cds',
                'window_start' => '2026-11-30',
                'window_end' => '2026-12-14',
                'cut_over_date' => '2026-11-01',
                'importable_statuses' => ['Hire Complete'],
                'max_records_per_call' => 50,
                'known_refs' => [
                    ['external_ref' => 'H1720', 'amount' => null],
                    ['external_ref' => 'H1723', 'amount' => '135.00'],
                ],
                'clients_with_email' => [],
            ]);
    });

    it('lists the clients whose email is already stored, so the task looks up only the others', function (): void {
        IngestServer::tool(SubmitRecords::class, submitArguments([
            cdsRaw('H1699', ['client' => ['email' => 'billing@dcp.example', 'phone' => '+45 00 00 00 00']]),
            cdsRaw('H1723'),
        ]))->assertOk();

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])
            ->assertStructuredContentPath('clients_with_email', ['DCP']);
    });

    it('starts the window at the cut-over when that is later', function (): void {
        $this->source->update(['cut_over_date' => '2026-12-05']);

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])
            ->assertStructuredContentPath('window_start', '2026-12-05')
            ->assertStructuredContentPath('window_end', '2026-12-14');
    });

    it('lists a hire by its Copenhagen date on the window\'s first day', function (string $pickupUtc, bool $listed): void {
        BillableItem::factory()->forSource($this->source)->create(['external_ref' => 'H9000', 'service_started_at' => $pickupUtc]);

        $refs = array_column(structuredContent(IngestServer::tool(GetSyncState::class, ['source' => 'cds']))['known_refs'] ?? [], 'external_ref');

        expect(in_array('H9000', $refs, true))->toBe($listed);
    })->with([
        '00:30 Copenhagen on 30 Nov' => ['2026-11-29 23:30:00', true],
        '23:30 Copenhagen on 29 Nov' => ['2026-11-29 22:30:00', false],
    ]);

    it('refuses to start before a cut-over date is set', function (): void {
        $this->source->update(['cut_over_date' => null]);

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])->assertHasErrors(['cut-over date not set']);
    });
});

describe('submit_records', function (): void {
    it('stores the records and answers received for each', function (): void {
        $arguments = submitArguments([cdsRaw('H1699'), cdsRaw('H1723')]);

        IngestServer::tool(SubmitRecords::class, $arguments)
            ->assertOk()
            ->assertStructuredContent([
                'run_id' => $arguments['run']['run_id'],
                'batch_index' => 1,
                'stored' => true,
                'results' => [
                    ['external_ref' => 'H1699', 'result' => 'received'],
                    ['external_ref' => 'H1723', 'result' => 'received'],
                ],
            ]);

        expect(RawRecord::query()->count())->toBe(2)
            ->and(BillableItem::query()->count())->toBe(2);
    });

    it('stores a repeated part once and gives the same answer', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')]);

        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();
        IngestServer::tool(SubmitRecords::class, $arguments)
            ->assertOk()
            ->assertStructuredContentPath('stored', false)
            ->assertStructuredContentPath('results', [['external_ref' => 'H1699', 'result' => 'received']]);

        expect(RawRecord::query()->count())->toBe(1);
    });

    it('refuses an invalid envelope and stores nothing', function (Closure $change, string $error): void {
        $arguments = $change(submitArguments([cdsRaw('H1699')]));

        IngestServer::tool(SubmitRecords::class, $arguments)->assertHasErrors([$error]);

        expect(RawRecord::query()->count())->toBe(0);
    })->with([
        'no run' => [fn (array $a): array => array_diff_key($a, ['run' => 0]), 'run'],
        'run_id not a UUID' => [fn (array $a): array => array_replace_recursive($a, ['run' => ['run_id' => 'run-1']]), 'run id'],
        'part beyond the count' => [fn (array $a): array => array_replace_recursive($a, ['run' => ['batch_index' => 3, 'batch_count' => 2]]), 'batch index'],
        'window backwards' => [fn (array $a): array => array_replace_recursive($a, ['run' => ['window_end' => '2026-11-01']]), 'window end'],
        'total with three decimals' => [fn (array $a): array => array_replace_recursive($a, ['run' => ['declared_total' => '85.001']]), 'declared total'],
        'no records' => [fn (array $a): array => [...$a, 'records' => []], 'records'],
    ]);

    it('refuses more than 50 records', function (): void {
        $arguments = submitArguments(array_fill(0, 51, cdsRaw('H1699')));

        IngestServer::tool(SubmitRecords::class, $arguments)->assertHasErrors(['Send at most 50 records per call']);

        expect(RawRecord::query()->count())->toBe(0);
    });

    it('accepts 50 records', function (): void {
        IngestServer::tool(SubmitRecords::class, submitArguments(array_fill(0, 50, cdsRaw('H1699'))))->assertOk();

        expect(RawRecord::query()->count())->toBe(50);
    });

    it('answers rejected for a malformed record and received for the rest', function (): void {
        $arguments = submitArguments([cdsRaw('H1699'), cdsRaw('H1723')]);
        unset($arguments['records'][1]['raw']['report_row']);

        IngestServer::tool(SubmitRecords::class, $arguments)
            ->assertOk()
            ->assertStructuredContentPath('results.0.result', 'received')
            ->assertStructuredContentPath('results.1.result', 'rejected')
            ->assertStructuredContentPath('results.1.errors.0.field', 'raw.report_row');
    });

    it('refuses a later part that declares different run values', function (array $change, string $field): void {
        $arguments = submitArguments([cdsRaw('H1699')], ['batch_count' => 2]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();

        IngestServer::tool(SubmitRecords::class, array_replace_recursive($arguments, ['run' => ['batch_index' => 2, ...$change]]))
            ->assertHasErrors(['different values: '.$field]);
    })->with([
        'row count' => [['declared_row_count' => 9], 'declared_row_count'],
        'total' => [['declared_total' => '1.00'], 'declared_total'],
        'window' => [['window_start' => '2026-12-01'], 'window_start'],
    ]);

    it('accepts a negative declared total (credits)', function (): void {
        IngestServer::tool(SubmitRecords::class, submitArguments([cdsRaw('H1699')], ['declared_total' => '-10.00']))->assertOk();
    });

    it('refuses more parts after the run finished', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')], ['batch_count' => 2]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();
        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])->assertOk();

        IngestServer::tool(SubmitRecords::class, array_replace_recursive($arguments, ['run' => ['batch_index' => 2]]))->assertHasErrors(['already finished']);
    });
});

describe('finish_run', function (): void {
    it('records a run with nothing to send as an empty completed batch, once', function (): void {
        $runId = (string) Str::uuid();
        $arguments = ['source' => 'cds', 'run_id' => $runId, 'batch_count' => 0, 'window_start' => '2026-11-30', 'window_end' => '2026-12-14'];

        $first = structuredContent(IngestServer::tool(FinishRun::class, $arguments)->assertOk());
        $this->travel(5)->minutes();
        $second = structuredContent(IngestServer::tool(FinishRun::class, $arguments)->assertOk());

        $batch = ImportBatch::query()->sole();

        expect($first['status'])->toBe('completed')
            ->and($first['checksum_match'])->toBeTrue()
            ->and($first['totals']['received'])->toBe(0)
            ->and($second)->toBe($first)
            ->and($batch->client_run_id)->toBe($runId)
            ->and($batch->batch_count)->toBe(0)
            ->and($batch->status)->toBe(ImportBatchStatus::Completed)
            ->and($batch->window_start?->toDateString())->toBe('2026-11-30')
            ->and($this->source->fresh()->last_import_at?->toDateTimeString())->toBe($batch->finished_at?->toDateTimeString());
    });

    it('refuses batch_count 0 for a run that already has parts', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id'], 'batch_count' => 0])
            ->assertHasErrors(['different values: batch_count']);

        expect(ImportBatch::query()->sole()->finished_at)->toBeNull();
    });

    it('refuses an empty run on an inactive source', function (): void {
        $this->source->update(['is_active' => false]);

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => (string) Str::uuid(), 'batch_count' => 0])
            ->assertHasErrors(['is not active']);

        expect(ImportBatch::query()->count())->toBe(0);
    });

    it('accepts batch_count only as 0 and still refuses an unknown run without it', function (): void {
        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => (string) Str::uuid(), 'batch_count' => 2])
            ->assertHasErrors(['batch_count is only sent as 0']);
        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => (string) Str::uuid()])
            ->assertHasErrors(['call finish_run with batch_count 0']);

        expect(ImportBatch::query()->count())->toBe(0);
    });

    it('closes a matching run as completed, with filtered records listed', function (): void {
        $arguments = submitArguments(array_values(cdsRecords()));
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])
            ->assertOk()
            ->assertStructuredContentPath('status', 'completed')
            ->assertStructuredContentPath('checksum_match', true)
            ->assertStructuredContentPath('totals.accepted', 4)
            ->assertStructuredContentPath('totals.rejected', 1)
            ->assertStructuredContentPath('declared.total', '1265.00')
            ->assertStructuredContentPath('received.total', '1265.00')
            ->assertStructuredContentPath('rejected.0.external_ref', 'H1727')
            ->assertStructuredContentPath('rejected.0.reason_code', 'status_not_importable');

        expect($this->source->fresh()?->last_import_at)->not->toBeNull();
    });

    it('matches the checksum and reports known_refs the same whatever the number format', function (Closure $format): void {
        $arguments = submitArguments([cdsRawWithMoneyAs('H1723', $format)], ['declared_total' => '135.00']);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])
            ->assertStructuredContentPath('status', 'completed')
            ->assertStructuredContentPath('checksum_match', true)
            ->assertStructuredContentPath('received.total', '135.00');

        IngestServer::tool(GetSyncState::class, ['source' => 'cds'])
            ->assertStructuredContentPath('known_refs', [['external_ref' => 'H1723', 'amount' => '135.00']]);
    })->with('number formats');

    it('closes a run whose declared total does not match as completed with errors', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')], ['declared_total' => '86.00']);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])
            ->assertStructuredContentPath('status', 'completed_with_errors')
            ->assertStructuredContentPath('checksum_match', false)
            ->assertStructuredContentPath('declared.total', '86.00')
            ->assertStructuredContentPath('received.total', '85.00');
    });

    it('closes a run with a missing part as completed with errors', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')], ['batch_count' => 2]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])
            ->assertStructuredContentPath('status', 'completed_with_errors')
            ->assertStructuredContentPath('batches.missing', 1);
    });

    it('answers the same when asked again', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();
        $first = structuredContent(IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']]));

        expect(structuredContent(IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])))->toBe($first);
    });

    it('answers processing while records are still pending', function (): void {
        $arguments = submitArguments([cdsRaw('H1699')]);
        IngestServer::tool(SubmitRecords::class, $arguments)->assertOk();
        RawRecord::query()->update(['status' => 'pending']);
        Queue::fake();

        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => $arguments['run']['run_id']])
            ->assertStructuredContentPath('status', 'processing')
            ->assertStructuredContentPath('pending', 1);

        expect($this->source->fresh()?->last_import_at)->toBeNull();
        Queue::assertPushed(App\Jobs\TransformBatchJob::class);
    });

    it('refuses an unknown run', function (): void {
        IngestServer::tool(FinishRun::class, ['source' => 'cds', 'run_id' => (string) Str::uuid()])->assertHasErrors(['No records were received']);
    });
});
