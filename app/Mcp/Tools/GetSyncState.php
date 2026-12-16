<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Ingestion\Exceptions\IngestException;
use App\Ingestion\SyncState;
use App\Mcp\Concerns\AuthorizesSourceIngest;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_sync_state')]
#[Description(<<<'TEXT'
Call this FIRST in every import run. Returns what to fetch from the source system.

Input: {"source": "cds"}

Output (example):
{"schema_version": "3", "source": "cds", "window_start": "2026-11-30", "window_end": "2026-12-14",
 "cut_over_date": "2026-11-01", "importable_statuses": ["Hire Complete"], "max_records_per_call": 50,
 "known_refs": [{"external_ref": "H1699", "amount": "85.00"}, {"external_ref": "H1720", "amount": null}],
 "clients_with_email": ["DCP"]}

- window_start / window_end: service (pickup) dates to fetch, inclusive, in local Copenhagen dates.
- importable_statuses: only hires with one of these statuses are imported; skip the others.
- known_refs: hires already stored, with the amount stored for each (fullRevenueIncTax as a
  decimal string, or null). Skip a known hire unless its current fullRevenueIncTax differs
  from "amount" (compare as numbers; null equals null). Re-send only hires whose amount changed.
- max_records_per_call: the most records one submit_records call may carry.
- clients_with_email: client codes whose email is already stored. For any other client code
  you send, add the client's email and phone (as the source returns them) to raw.client.
Returns an error "cut-over date not set" when nothing may be imported yet: stop and report it.
TEXT)]
#[IsReadOnly]
final class GetSyncState extends Tool
{
    use AuthorizesSourceIngest;

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->description('The source key, e.g. "cds".')->required(),
        ];
    }

    public function handle(Request $request, SyncState $syncState): Response|ResponseFactory
    {
        $request->validate(['source' => ['required', 'string', 'max:32']]);
        $source = $this->authorizedSource($request);

        try {
            return Response::structured($syncState->for($source));
        } catch (IngestException $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
