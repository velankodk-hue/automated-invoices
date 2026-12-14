<?php

declare(strict_types=1);

use App\Enums\BlockerType;
use App\Models\BillableItem;
use App\Models\CustomerMapping;
use App\Models\EconomicAgreement;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\ItemBlocker;
use App\Models\MerchantChargeDecision;
use App\Models\SourceClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Every guarantee in docs/database-schema.md §5, proven by an insert the database refuses.
 */

it('refuses the same item twice from one source', function (): void {
    $item = BillableItem::factory()->create();

    BillableItem::factory()->forSource($item->source)->create(['external_ref' => $item->external_ref]);
})->throws(QueryException::class, 'Duplicate entry');

it('accepts the same external ref from another source', function (): void {
    $item = BillableItem::factory()->create();

    expect(BillableItem::factory()->create(['external_ref' => $item->external_ref])->exists)->toBeTrue();
});

it('refuses the same MCP run twice', function (): void {
    $batch = ImportBatch::factory()->create();

    ImportBatch::factory()->create(['source_id' => $batch->source_id, 'client_run_id' => $batch->client_run_id]);
})->throws(QueryException::class, 'Duplicate entry');

it('refuses the same file twice', function (): void {
    $batch = ImportBatch::factory()->create(['file_checksum' => str_repeat('a', 64)]);

    ImportBatch::factory()->create(['source_id' => $batch->source_id, 'file_checksum' => $batch->file_checksum]);
})->throws(QueryException::class, 'Duplicate entry');

it('refuses two invoices for one item', function (): void {
    $invoice = Invoice::factory()->create();

    Invoice::factory()->create(['billable_item_id' => $invoice->billable_item_id]);
})->throws(QueryException::class, 'Duplicate entry');

it('refuses linking the same draft twice in one agreement', function (): void {
    $invoice = Invoice::factory()->draftCreated(4711)->create();

    Invoice::factory()->draftCreated(4711)->create(['economic_agreement_id' => $invoice->economic_agreement_id]);
})->throws(QueryException::class, 'Duplicate entry');

it('allows the same draft number in another agreement', function (): void {
    Invoice::factory()->draftCreated(4711)->create();

    expect(Invoice::factory()->draftCreated(4711)->create()->exists)->toBeTrue();
});

it('refuses two merchant charge decisions for one external ref', function (): void {
    $decision = MerchantChargeDecision::factory()->create();

    MerchantChargeDecision::factory()->create(['source_id' => $decision->source_id, 'external_ref' => $decision->external_ref]);
})->throws(QueryException::class, 'Duplicate entry');

it('refuses a second open blocker for the same item, type and field', function (): void {
    $blocker = ItemBlocker::factory()->create();

    ItemBlocker::factory()->create(['billable_item_id' => $blocker->billable_item_id]);
})->throws(QueryException::class, 'Duplicate entry');

it('refuses a second open blocker without a field', function (): void {
    $blocker = ItemBlocker::factory()->ofType(BlockerType::AmountInvalid)->create();

    ItemBlocker::factory()->ofType(BlockerType::AmountInvalid)->create(['billable_item_id' => $blocker->billable_item_id]);
})->throws(QueryException::class, 'Duplicate entry');

it('allows a new open blocker once the previous one is resolved', function (): void {
    $resolved = ItemBlocker::factory()->resolved()->create();

    $open = ItemBlocker::factory()->create(['billable_item_id' => $resolved->billable_item_id]);

    expect($open->exists)->toBeTrue()
        ->and(ItemBlocker::query()->where('billable_item_id', $resolved->billable_item_id)->count())->toBe(2);
});

it('allows open blockers of one type on different fields', function (): void {
    $first = ItemBlocker::factory()->ofType(BlockerType::TripScopeUnresolved, 'locations.0.address')->create();

    $second = ItemBlocker::factory()->ofType(BlockerType::TripScopeUnresolved, 'locations.1.address')
        ->create(['billable_item_id' => $first->billable_item_id]);

    expect($second->exists)->toBeTrue();
});

it('refuses a second active customer link for a client in one agreement', function (): void {
    $mapping = CustomerMapping::factory()->create();

    CustomerMapping::factory()->create([
        'source_client_id' => $mapping->source_client_id,
        'economic_agreement_id' => $mapping->economic_agreement_id,
    ]);
})->throws(QueryException::class, 'Duplicate entry');

it('allows a new customer link once the previous one is invalidated', function (): void {
    $old = CustomerMapping::factory()->invalidated()->create();

    $new = CustomerMapping::factory()->create([
        'source_client_id' => $old->source_client_id,
        'economic_agreement_id' => $old->economic_agreement_id,
    ]);

    expect($new->exists)->toBeTrue()
        ->and($old->sourceClient->activeMapping?->is($new))->toBeTrue();
});

it('lets several clients share one e-conomic customer', function (): void {
    $agreement = EconomicAgreement::factory()->create();
    CustomerMapping::factory()->create(['economic_agreement_id' => $agreement->id, 'economic_customer_number' => 1234]);

    $second = CustomerMapping::factory()->create(['economic_agreement_id' => $agreement->id, 'economic_customer_number' => 1234]);

    expect($second->exists)->toBeTrue();
});

it('refuses an unknown value in a status or type column', function (string $table, Closure $create, string $column): void {
    /** @var Model $row */
    $row = $create();

    $row->getConnection()->table($table)->where('id', $row->getKey())->update([$column => 'not_a_value']);
})->with([
    'raw record reason' => ['raw_records', fn (): Model => App\Models\RawRecord::factory()->create(), 'reason_code'],
    'item status' => ['billable_items', fn (): Model => BillableItem::factory()->create(), 'status'],
    'trip scope' => ['billable_items', fn (): Model => BillableItem::factory()->create(), 'trip_scope'],
    'source channel' => ['sources', fn (): Model => BillableItem::factory()->create()->source, 'channel'],
    'product strategy' => ['sources', fn (): Model => BillableItem::factory()->create()->source, 'product_strategy'],
    'batch status' => ['import_batches', fn (): Model => ImportBatch::factory()->create(), 'status'],
    'batch channel' => ['import_batches', fn (): Model => ImportBatch::factory()->create(), 'channel'],
    'raw record status' => ['raw_records', fn (): Model => App\Models\RawRecord::factory()->create(), 'status'],
    'location role' => ['item_locations', fn (): Model => App\Models\ItemLocation::factory()->create(), 'role'],
    'blocker type' => ['item_blockers', fn (): Model => ItemBlocker::factory()->create(), 'type'],
    'blocker kind' => ['item_blockers', fn (): Model => ItemBlocker::factory()->create(), 'kind'],
    'blocker resolution' => ['item_blockers', fn (): Model => ItemBlocker::factory()->resolved()->create(), 'resolution'],
    'match method' => ['customer_mappings', fn (): Model => CustomerMapping::factory()->create(), 'match_method'],
    'country source' => ['address_country_cache', fn (): Model => App\Models\AddressCountryCache::factory()->create(), 'source'],
    'invoice status' => ['invoices', fn (): Model => Invoice::factory()->create(), 'status'],
    'invoice line kind' => ['invoice_lines', fn (): Model => App\Models\InvoiceLine::factory()->create(), 'kind'],
    'agreement status' => ['economic_agreements', fn (): Model => EconomicAgreement::factory()->create(), 'status'],
    'api service' => ['api_logs', fn (): Model => App\Models\ApiLog::factory()->create(), 'service'],
])->throws(QueryException::class, 'Check constraint');

it('refuses an enum value in the wrong case', function (string $value): void {
    $item = BillableItem::factory()->create();

    DB::table('billable_items')->where('id', $item->id)->update(['status' => $value]);
})->with(['Received', 'QUEUED'])->throws(QueryException::class, 'billable_items_status_check');

it('refuses an excluded item without an exclusion date, and the reverse', function (array $attributes): void {
    $item = BillableItem::factory()->create();

    DB::table('billable_items')->where('id', $item->id)->update($attributes);
})->with([
    'excluded, no date' => [['status' => 'excluded']],
    'date, not excluded' => [['excluded_at' => '2026-12-11 10:00:00']],
])->throws(QueryException::class, 'billable_items_excluded_check');

it('refuses a blocker resolution without a resolved date', function (): void {
    $blocker = ItemBlocker::factory()->create();

    DB::table('item_blockers')->where('id', $blocker->id)->update(['resolution' => 'fixed']);
})->throws(QueryException::class, 'item_blockers_resolved_check');

it('refuses an invalidated customer link without a reason', function (): void {
    $mapping = CustomerMapping::factory()->create();

    DB::table('customer_mappings')->where('id', $mapping->id)->update(['invalidated_at' => '2026-12-11 10:00:00']);
})->throws(QueryException::class, 'customer_mappings_invalidated_check');

it('refuses a negative amount', function (): void {
    BillableItem::factory()->create(['amount_minor' => -1]);
})->throws(QueryException::class, 'billable_items_amount_minor_check');

it('accepts a missing or zero amount, which becomes a blocker instead', function (?int $amount): void {
    expect(BillableItem::factory()->create(['amount_minor' => $amount])->exists)->toBeTrue();
})->with([null, 0]);

it('refuses an invoice whose gross is not net plus VAT', function (): void {
    Invoice::factory()->create(['net_minor' => 42_500, 'vat_minor' => 0, 'gross_minor' => 42_501]);
})->throws(QueryException::class, 'invoices_gross_minor_check');

it('refuses a currency that is not three capital letters', function (string $currency): void {
    BillableItem::factory()->create(['currency' => $currency]);
})->with(['eur', 'EU', 'E1R'])->throws(QueryException::class, 'billable_items_currency_check');

it('refuses deleting a client that still has items', function (): void {
    $item = BillableItem::factory()->create();

    SourceClient::query()->whereKey($item->source_client_id)->delete();
})->throws(QueryException::class, 'foreign key constraint fails');

it('refuses deleting an item that has an invoice', function (): void {
    $invoice = Invoice::factory()->create();

    BillableItem::query()->whereKey($invoice->billable_item_id)->delete();
})->throws(QueryException::class, 'foreign key constraint fails');

it('deletes an item\'s locations with it, and an invoice\'s lines with it', function (): void {
    $item = BillableItem::factory()->withLocations(['Kastrup Airport, Denmark', 'Nyhavn 1, Copenhagen, Denmark'])->create();
    $line = App\Models\InvoiceLine::factory()->create();

    $item->delete();
    $line->invoice->delete();

    expect(App\Models\ItemLocation::query()->count())->toBe(0)
        ->and(App\Models\InvoiceLine::query()->count())->toBe(0);
});

it('refuses a connected e-conomic agreement without a grant token', function (): void {
    EconomicAgreement::factory()->create(['grant_token' => null]);
})->throws(QueryException::class, 'economic_agreements_connected_token_check');

it('allows a revoked e-conomic agreement without a grant token', function (): void {
    expect(EconomicAgreement::factory()->revoked()->create()->grant_token)->toBeNull();
});

it('keeps API logs independent of users: no foreign key, so a log write never waits on the caller\'s transaction', function (): void {
    $user = App\Models\User::factory()->create();
    $log = App\Models\ApiLog::factory()->create(['user_id' => $user->id]);

    $user->delete();

    expect(App\Models\ApiLog::query()->find($log->id)?->user_id)->toBe($user->id);
});
