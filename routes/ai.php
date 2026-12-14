<?php

declare(strict_types=1);

use App\Http\Middleware\LimitRequestSize;
use App\Mcp\Servers\IngestServer;
use Laravel\Mcp\Facades\Mcp;

// Source records come in here (docs/application-spec.md §2). Bearer tokens only
// (sanctum.guard is empty), one service user and ability ingest:<source> per source.
Mcp::web('/mcp/ingest', IngestServer::class)
    ->middleware([LimitRequestSize::class.':2048', 'auth:sanctum', 'throttle:mcp-ingest'])
    ->name('mcp.ingest');
