<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Ingestion\Exceptions\IngestException;
use App\Ingestion\IngestPipeline;
use App\Mcp\Concerns\AuthorizesSourceIngest;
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
Call once after the last submit_records of a run. Waits up to 20 seconds for the records to be
transformed, closes the run and checks it against declared_row_count and declared_total.

Input: {"source": "cds", "run_id": "0b6c2a8e-4f1d-4c6b-9a57-2d1f0e3b7c11"}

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
            'run_id' => $schema->string()->description('The run_id used in submit_records.')->required(),
        ];
    }

    public function handle(Request $request, IngestPipeline $pipeline): Response|ResponseFactory
    {
        /** @var array{run_id: string} $input */
        $input = $request->validate([
            'source' => ['required', 'string', 'max:32'],
            'run_id' => ['required', 'uuid'],
        ]);

        // A run that started before the source was deactivated may still be closed.
        $source = $this->authorizedSource($request, mustBeActive: false);

        try {
            $summary = $pipeline->finish($source, strtolower($input['run_id']));
        } catch (IngestException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::structured(['source' => $source->key, ...$summary->toArray()]);
    }
}
