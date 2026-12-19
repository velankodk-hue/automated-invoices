<?php

declare(strict_types=1);

use App\Enums\AlertCondition;
use App\Enums\TaskKey;
use App\Models\Alert;
use App\Models\EconomicAgreement;
use App\Support\Operations\TaskRuns;

beforeEach(function (): void {
    config(['operations.health_token' => 'health-test-token']);
    TaskRuns::record(TaskKey::Scheduler);
    TaskRuns::record(TaskKey::queueHeartbeat('default'));
    TaskRuns::record(TaskKey::queueHeartbeat('economic'));
});

it('does not exist until a token is configured', function (): void {
    config(['operations.health_token' => null]);

    $this->getJson(route('health'), ['Authorization' => 'Bearer anything'])->assertNotFound();
});

it('refuses a missing or wrong token', function (?string $header): void {
    $this->getJson(route('health'), $header === null ? [] : ['Authorization' => $header])
        ->assertUnauthorized()
        ->assertExactJson(['status' => 'unauthorized']);
})->with([
    'none' => [null],
    'wrong' => ['Bearer not-the-token'],
    'not bearer' => ['Basic health-test-token'],
]);

it('reports every check without secrets', function (): void {
    $agreement = EconomicAgreement::factory()->create(['verified_at' => now()]);

    $response = $this->getJson(route('health'), ['Authorization' => 'Bearer health-test-token'])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.status', 'ok')
        ->assertJsonPath('checks.cache.status', 'ok')
        ->assertJsonPath('checks.scheduler.status', 'ok')
        ->assertJsonPath('checks.economic.connection', 'connected')
        ->assertJsonPath('checks.queue_default.status', 'ok')
        ->assertJsonPath('checks.queue_economic.status', 'ok')
        ->assertJsonPath('checks.failed_jobs.status', 'ok');

    expect($response->getContent())
        ->not->toContain((string) $agreement->agreement_number)
        ->not->toContain('health-test-token');
});

it('warns about failed jobs without failing', function (): void {
    EconomicAgreement::factory()->create(['verified_at' => now()]);
    DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'redis', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

    $this->getJson(route('health'), ['Authorization' => 'Bearer health-test-token'])
        ->assertOk()
        ->assertJsonPath('status', 'warn')
        ->assertJsonPath('checks.failed_jobs.last_24_hours', 1);
});

it('fails when the scheduler has stopped, and raises the alert itself', function (): void {
    EconomicAgreement::factory()->create(['verified_at' => now()]);
    superAdmin();
    $this->travel(11)->minutes();
    TaskRuns::record(TaskKey::queueHeartbeat('default'));
    TaskRuns::record(TaskKey::queueHeartbeat('economic'));

    $this->getJson(route('health'), ['Authorization' => 'Bearer health-test-token'])
        ->assertStatus(503)
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('checks.scheduler.status', 'fail');

    expect(Alert::query()->where('condition', AlertCondition::SchedulerNotRunning)->whereNull('resolved_at')->exists())->toBeTrue();
});

it('fails a queue whose worker has never run once the scheduler is running', function (): void {
    EconomicAgreement::factory()->create(['verified_at' => now()]);
    App\Models\TaskRun::query()->where('key', TaskKey::queueHeartbeat('economic'))->delete();

    $this->getJson(route('health'), ['Authorization' => 'Bearer health-test-token'])
        ->assertStatus(503)
        ->assertJsonPath('checks.queue_economic.status', 'fail')
        ->assertJsonPath('checks.queue_economic.worker_heartbeat_seconds_ago', null)
        ->assertJsonPath('checks.queue_default.status', 'ok');
});
