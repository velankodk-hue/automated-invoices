<?php

declare(strict_types=1);

use App\Actions\Ingest\CreateIngestToken;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->source = cdsSource();
});

/**
 * @param  array<string, mixed>  $arguments
 */
function callIngestTool(string $tool, array $arguments, ?string $token = null): TestResponse
{
    $headers = ['Accept' => 'application/json, text/event-stream'];

    if ($token !== null) {
        $headers['Authorization'] = 'Bearer '.$token;
    }

    return test()->postJson('/mcp/ingest', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => $tool, 'arguments' => $arguments],
    ], $headers);
}

it('answers a call with a valid token', function (): void {
    $token = app(CreateIngestToken::class)->handle(superAdmin(), $this->source, 'Scheduled task');

    callIngestTool('get_sync_state', ['source' => 'cds'], $token)
        ->assertOk()
        ->assertJsonPath('result.structuredContent.source', 'cds');
});

it('refuses a call without a token', function (): void {
    callIngestTool('get_sync_state', ['source' => 'cds'])->assertUnauthorized();
});

it('refuses a signed-in browser session without a token', function (): void {
    $this->actingAs(superAdmin());

    callIngestTool('get_sync_state', ['source' => 'cds'])->assertUnauthorized();
});

it('refuses an expired token', function (): void {
    $token = app(CreateIngestToken::class)->handle(superAdmin(), $this->source, 'Scheduled task', 1);
    $this->travel(2)->days();

    callIngestTool('get_sync_state', ['source' => 'cds'], $token)->assertUnauthorized();
});

it('refuses a token whose service user was deactivated', function (): void {
    $token = app(CreateIngestToken::class)->handle(superAdmin(), $this->source, 'Scheduled task');
    User::query()->where('service_source_id', $this->source->id)->update(['is_active' => false]);

    callIngestTool('get_sync_state', ['source' => 'cds'], $token)
        ->assertOk()
        ->assertJsonPath('result.isError', true);
});

it('refuses a request over 2 MB before reading it', function (): void {
    $token = app(CreateIngestToken::class)->handle(superAdmin(), $this->source, 'Scheduled task');

    callIngestTool('submit_records', ['source' => 'cds', 'padding' => str_repeat('x', 2 * 1024 * 1024)], $token)->assertStatus(413);
});
