<?php

declare(strict_types=1);

use App\Actions\Customers\LinkCustomer;
use App\Blockers\BlockerEngine;
use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Enums\MatchMethod;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Jobs\FindCustomerCandidatesJob;
use App\Models\BillableItem;
use App\Models\SourceClient;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

it('takes the sample hires to 0 blockers once their clients are linked, except H1720 (no amount)', function (): void {
    Http::preventStrayRequests();
    Sleep::fake(syncWithCarbon: true);
    Http::fake(['restapi.e-conomic.com/customers/*' => Http::response(economicCustomer(112))]);
    Queue::fake([FindCustomerCandidatesJob::class]);
    $source = blockerWorld();
    geoReferenceData();

    $records = array_map(fn (string $ref): array => ['external_ref' => $ref, 'raw' => cdsRaw($ref)], array_keys(cdsRecords()));
    app(IngestPipeline::class)->receive($source, User::factory()->create(), new RunData((string) Str::uuid(), 1, 1), $records);

    $open = BillableItem::query()->whereIn('status', BlockerEngine::OPEN_STATUSES)->get();
    expect($open)->not->toBeEmpty()
        ->and($open->every(fn (BillableItem $item): bool => $item->status === ItemStatus::Blocked))->toBeTrue();

    foreach (SourceClient::query()->whereIn('id', $open->pluck('source_client_id'))->get() as $client) {
        app(LinkCustomer::class)->handle(superAdmin(), $client, 112, MatchMethod::AdminSelected);
    }

    $statuses = BillableItem::query()->whereIn('id', $open->pluck('id'))->pluck('status', 'external_ref')->map(fn (ItemStatus $status): string => $status->value)->all();
    $blocked = array_keys(array_filter($statuses, fn (string $status): bool => $status === ItemStatus::Blocked->value));

    expect($blocked)->toBe(['H1720'])
        ->and(BillableItem::query()->where('external_ref', 'H1720')->sole()->openBlockers()->pluck('type')->all())->toBe([BlockerType::AmountInvalid])
        ->and(array_unique(array_values(array_diff_key($statuses, ['H1720' => true]))))->toBe([ItemStatus::Queued->value]);
});
