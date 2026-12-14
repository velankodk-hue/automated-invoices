<?php

declare(strict_types=1);

use App\Models\ApiLog;
use App\Models\BillableItem;
use App\Models\EconomicAgreement;
use App\Models\Invoice;
use App\Models\ItemBlocker;
use App\Models\RawRecord;
use App\Models\Source;
use App\Settings\InvoicingSettings;
use App\Support\PayloadHash;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('gives the same payload hash after a round trip through a MySQL json column', function (array $record): void {
    $raw = RawRecord::factory()->create(['payload' => $record, 'payload_hash' => PayloadHash::of($record)]);

    $stored = RawRecord::query()->findOrFail($raw->id);

    expect(PayloadHash::of($stored->payload))->toBe($stored->payload_hash);
})->with(function (): array {
    /** @var array{records: list<array<string, mixed>>} $fixture */
    $fixture = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/cds/records.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_map(fn (array $record): array => [$record], $fixture['records']);
});

it('stores timestamps with microseconds', function (Closure $create, string $column): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00.123456'));
    $model = $create();

    expect((string) $model->getConnection()->table($model->getTable())->where('id', $model->getKey())->value($column))->toBe('2026-12-11 10:00:00.123456')
        ->and($model->fresh()?->{$column}->format('u'))->toBe('123456');
})->with([
    'item created_at' => [fn () => BillableItem::factory()->create(), 'created_at'],
    'raw record received_at' => [fn () => RawRecord::factory()->create(), 'received_at'],
    'blocker detected_at' => [fn () => ItemBlocker::factory()->create(), 'detected_at'],
    'api log created_at' => [fn () => ApiLog::factory()->create(), 'created_at'],
]);

it('stores a date as that day even in the last half-second before midnight', function (): void {
    $invoice = Invoice::factory()->create(['invoice_date' => CarbonImmutable::parse('2026-12-11 23:59:59.9')]);

    expect(DB::table('invoices')->where('id', $invoice->id)->value('invoice_date'))->toBe('2026-12-11');
});

it('encrypts the grant token and the source config at rest', function (): void {
    $agreement = EconomicAgreement::factory()->create(['grant_token' => 'secret-grant']);
    $source = Source::factory()->create(['config' => ['api_key' => 'secret-key']]);

    expect(DB::table('economic_agreements')->where('id', $agreement->id)->value('grant_token'))->not->toContain('secret-grant')
        ->and(DB::table('sources')->where('id', $source->id)->value('config'))->not->toContain('secret-key')
        ->and($agreement->fresh()?->grant_token)->toBe('secret-grant')
        ->and($source->fresh()?->config)->toBe(['api_key' => 'secret-key']);
});

it('loads the invoicing defaults', function (): void {
    $settings = app(InvoicingSettings::class);

    expect($settings->product_international)->toBe('1002')
        ->and($settings->product_domestic)->toBe('1008')
        ->and($settings->product_merchant_charge)->toBe('1007')
        ->and($settings->merchant_charge_rate_bps)->toBe(400)
        ->and($settings->adhoc_customer_number)->toBe(111)
        ->and($settings->auto_link_customers)->toBeTrue()
        ->and($settings->missed_run_alert_hours)->toBe(26)
        ->and($settings->default_layout_number)->toBeNull()
        ->and($settings->default_payment_terms_number)->toBeNull()
        ->and($settings->default_vat_zone_number)->toBeNull();
});
