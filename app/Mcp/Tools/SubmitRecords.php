<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Ingestion\Data\ReceivedRecord;
use App\Ingestion\Data\RunData;
use App\Ingestion\Exceptions\IngestException;
use App\Ingestion\IngestPipeline;
use App\Ingestion\SyncState;
use App\Mcp\Concerns\AuthorizesSourceIngest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('submit_records')]
#[Description(<<<'TEXT'
Sends one batch (1–50) of source records, RAW AND UNCHANGED, as one part of an import run.
The server stores them first and transforms them afterwards; call finish_run when every part is sent.

Input:
{
  "source": "cds",
  "run": {
    "run_id": "0b6c2a8e-4f1d-4c6b-9a57-2d1f0e3b7c11",   // one new UUID per run, the same for every part
    "batch_index": 1,                                   // this part, 1..batch_count
    "batch_count": 2,                                   // how many parts this run has
    "window_start": "2026-11-30",                       // from get_sync_state
    "window_end": "2026-12-14",
    "declared_row_count": 63,                           // records in ALL parts of the run
    "declared_total": "18450.00"                        // sum of report_row.fullRevenueIncTax over ALL parts, null as 0, 2 decimals
  },
  "records": [
    {"external_ref": "H1699",
     "raw": {"client": {"client_code": "DCP", "client_name": "DCP Solutions GmbH"},
             "hire": { ...get_hire output, unchanged... },
             "report_row": { ...the get_report_table(Hire) row with hireNo = H1699, unchanged... }}}
  ]
}

Rules: never edit, map, translate or summarise the records; never add data from elsewhere.
Sending the same part (same run_id and batch_index) again is safe: it is stored once and gets the same answer.
Output: {"run_id": "...", "batch_index": 1, "stored": true, "results": [{"external_ref": "H1699", "result": "received"}]}
A record without external_ref or raw.client/hire/report_row comes back "rejected" with "errors"; the others are "received".
TEXT)]
#[IsIdempotent]
final class SubmitRecords extends Tool
{
    use AuthorizesSourceIngest;

    /** Matches the 2 MB request limit on the route, for callers that don't come over HTTP. */
    private const int MAX_BYTES = 2 * 1024 * 1024;

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->description('The source key, e.g. "cds".')->required(),
            'run' => $schema->object([
                'run_id' => $schema->string()->description('A UUID for the whole run, the same in every part.')->required(),
                'batch_index' => $schema->integer()->description('This part, from 1 to batch_count.')->required(),
                'batch_count' => $schema->integer()->description('How many parts the run has.')->required(),
                'window_start' => $schema->string()->description('YYYY-MM-DD, from get_sync_state.')->required(),
                'window_end' => $schema->string()->description('YYYY-MM-DD, from get_sync_state.')->required(),
                'declared_row_count' => $schema->integer()->description('Number of records in all parts together.')->required(),
                'declared_total' => $schema->string()->description('Sum of report_row.fullRevenueIncTax over all parts (null as 0), e.g. "18450.00".')->required(),
            ])->description('The run this part belongs to.')->required(),
            'records' => $schema->array()->items($schema->object([
                'external_ref' => $schema->string()->description('The hire ref, e.g. "H1699".')->required(),
                'raw' => $schema->object()->description('{client, hire, report_row} exactly as the source returned them.')->required(),
            ]))->min(1)->max(SyncState::MAX_RECORDS_PER_CALL)->description('1 to 50 records.')->required(),
        ];
    }

    public function handle(Request $request, IngestPipeline $pipeline): Response|ResponseFactory
    {
        /** @var array{run: array{run_id: string, batch_index: int, batch_count: int, window_start: string, window_end: string, declared_row_count: int, declared_total: string}, records: list<mixed>} $input */
        $input = $request->validate([
            'source' => ['required', 'string', 'max:32'],
            'run' => ['required', 'array'],
            'run.run_id' => ['required', 'uuid'],
            'run.batch_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'run.batch_index' => ['required', 'integer', 'min:1', 'lte:run.batch_count'],
            'run.window_start' => ['required', 'date_format:Y-m-d'],
            'run.window_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:run.window_start'],
            'run.declared_row_count' => ['required', 'integer', 'min:0'],
            'run.declared_total' => ['required', 'string', 'regex:/^-?\d{1,13}(\.\d{1,2})?$/'],
            'records' => ['required', 'list', 'min:1', 'max:'.SyncState::MAX_RECORDS_PER_CALL],
        ], [
            'records.max' => 'Send at most :max records per call; split the run into more parts.',
        ]);

        $source = $this->authorizedSource($request);

        if (strlen((string) json_encode($request->all())) > self::MAX_BYTES) {
            return Response::error('The request is larger than 2 MB; send fewer records per part.');
        }

        /** @var User $actor checked by authorizedSource() */
        $actor = $request->user();
        $run = $input['run'];

        try {
            $result = $pipeline->receive($source, $actor, new RunData(
                runId: strtolower($run['run_id']),
                batchIndex: (int) $run['batch_index'],
                batchCount: (int) $run['batch_count'],
                windowStart: CarbonImmutable::parse($run['window_start']),
                windowEnd: CarbonImmutable::parse($run['window_end']),
                declaredRowCount: (int) $run['declared_row_count'],
                declaredTotal: $run['declared_total'],
            ), $input['records']);
        } catch (IngestException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::structured([
            'run_id' => $result->batch->client_run_id,
            'batch_index' => $result->batchIndex,
            'stored' => ! $result->alreadyReceived,
            'results' => array_map(static fn (ReceivedRecord $record): array => $record->toArray(), $result->records),
        ]);
    }
}
