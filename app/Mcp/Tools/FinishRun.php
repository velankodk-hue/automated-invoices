<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Ingestion\Data\RunData;
use App\Ingestion\Exceptions\IngestException;
use App\Ingestion\IngestPipeline;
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

#[Name('finish_run')]
#[Description(<<<'TEXT'
Call once at the end of EVERY run, also when there was nothing to send. Waits up to 20 seconds
for the records to be transformed, closes the run and checks it against declared_row_count and
declared_total.

Input after submit_records: {"source": "cds", "run_id": "0b6c2a8e-4f1d-4c6b-9a57-2d1f0e3b7c11"}
Input when nothing was sent (no submit_records calls; records the run with 0 records):
{"source": "cds", "run_id": "<new uuid>", "batch_count": 0, "window_start": "2026-11-30", "window_end": "2026-12-14"}

Output (example):
{"run_id": "...", "status": "completed", "pending": 0,
 "totals": {"received": 5, "accepted": 3, "duplicate": 1, "updated": 0, "changed_after_draft": 0, "deferred": 0, "rejected": 1},
 "declared": {"row_count": 5, "total": "1265.00"}, "received": {"row_count": 5, "total": "1265.00"},
 "checksum_match": true, "batches": {"declared": 1, "received": 1, "missing": 0},
 "rejected": [{"external_ref": "H1727", "reason_code": "status_not_importable", "errors": [{"field": "status_in_source", "message": "..."}]}]}

status: "completed"; "completed_with_errors" (checksum mismatch, missing parts or a data error);
or "processing" (records still being transformed: call finish_run again in about 30 seconds).
reason_code "status_not_importable" and "before_cut_over" are expected filtering, not errors.
Report the status, the totals and every rejected ref with its errors.
TEXT)]
#[IsIdempotent]
final class FinishRun extends Tool
{
    use AuthorizesSourceIngest;

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->description('The source key, e.g. "cds".')->required(),
            'run_id' => $schema->string()->description('The run_id used in submit_records (a new UUID when nothing was sent).')->required(),
            'batch_count' => $schema->integer()->description('Only when nothing was sent: 0. Leave it out after submit_records.'),
            'window_start' => $schema->string()->description('With batch_count 0: the window_start from get_sync_state, YYYY-MM-DD.'),
            'window_end' => $schema->string()->description('With batch_count 0: the window_end from get_sync_state, YYYY-MM-DD.'),
        ];
    }

    public function handle(Request $request, IngestPipeline $pipeline): Response|ResponseFactory
    {
        /** @var array{run_id: string, batch_count?: int|null, window_start?: string|null, window_end?: string|null} $input */
        $input = $request->validate([
            'source' => ['required', 'string', 'max:32'],
            'run_id' => ['required', 'uuid'],
            'batch_count' => ['nullable', 'integer', 'in:0'],
            'window_start' => ['nullable', 'date_format:Y-m-d'],
            'window_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:window_start'],
        ], [
            'batch_count.in' => 'batch_count is only sent as 0, for a run with nothing to send; leave it out after submit_records.',
        ]);

        // A run that started before the source was deactivated may still be closed; an
        // empty run on an inactive source is refused by the pipeline.
        $source = $this->authorizedSource($request, mustBeActive: false);
        $runId = strtolower($input['run_id']);

        /** @var User $actor checked by authorizedSource() */
        $actor = $request->user();

        try {
            $summary = ($input['batch_count'] ?? null) === 0
                ? $pipeline->finishEmpty($source, $actor, new RunData(
                    runId: $runId,
                    batchIndex: 0,
                    batchCount: 0,
                    windowStart: isset($input['window_start']) ? CarbonImmutable::parse($input['window_start']) : null,
                    windowEnd: isset($input['window_end']) ? CarbonImmutable::parse($input['window_end']) : null,
                ))
                : $pipeline->finish($source, $runId);
        } catch (IngestException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::structured(['source' => $source->key, ...$summary->toArray()]);
    }
}
