<?php

declare(strict_types=1);

use App\Enums\BlockerType;
use App\Enums\ItemStatus;
use App\Enums\Role;
use App\Ingestion\Data\RunData;
use App\Ingestion\IngestPipeline;
use App\Livewire\Pages\PaymentLinks;
use App\Models\BillableItem;
use App\Models\MerchantChargeDecision;
use App\Models\SourceClient;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('records an answer before the hire is imported, and the import satisfies rule 10 with it', function (): void {
    // The customer lookups ingest queues are tested in Customers\FindCustomerCandidatesTest.
    Queue::fake([App\Jobs\FindCustomerCandidatesJob::class, App\Jobs\EnsureAdhocMappingJob::class]);
    $source = blockerWorld();
    $billing = userWithRole(Role::Billing);

    Livewire::actingAs($billing)->test(PaymentLinks::class)
        ->call('openForm')
        ->assertSet('formSource', $source->key)
        ->set('formRef', 'h1699')
        ->set('formAnswer', 'yes')
        ->set('formLinkSentOn', '2026-12-01')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('H1699')
        ->assertSee(__('Not yet'));

    geoReferenceData();
    SourceClient::factory()->create(['source_id' => $source->id, 'external_code' => 'DCP', 'may_pay_by_link' => true]);
    app(IngestPipeline::class)->receive($source, $billing, new RunData((string) Str::uuid(), 1, 1), [['external_ref' => 'H1699', 'raw' => cdsRaw('H1699')]]);
    $item = BillableItem::query()->where('external_ref', 'H1699')->sole();

    expect(MerchantChargeDecision::query()->sole()->billable_item_id)->toBe($item->id)
        ->and($item->openBlockers()->where('type', BlockerType::MerchantChargeUnanswered)->exists())->toBeFalse();
});

it('validates the form', function (): void {
    blockerWorld();

    Livewire::actingAs(userWithRole(Role::Billing))->test(PaymentLinks::class)
        ->call('openForm')
        ->set('formRef', 'H 17')
        ->call('save')
        ->assertHasErrors(['formAnswer'])
        ->set('formAnswer', 'no')
        ->call('save')
        ->assertHasErrors(['external_ref']);
});

it('refuses to change an answer once the draft is being built', function (): void {
    $item = readyHire(['external_ref' => 'H1723'], ['may_pay_by_link' => true]);
    $decision = MerchantChargeDecision::factory()->create(['source_id' => $item->source_id, 'external_ref' => 'H1723', 'billable_item_id' => $item->id, 'applies' => false]);
    BillableItem::query()->whereKey($item->id)->update(['status' => ItemStatus::CreatingDraft]);

    Livewire::actingAs(userWithRole(Role::Billing))->test(PaymentLinks::class)
        ->assertDontSee(__('Change'))
        ->call('openForm', $decision->id)
        ->set('formAnswer', 'yes')
        ->call('save')
        ->assertHasErrors('applies');

    expect($decision->refresh()->applies)->toBeFalse();
});

it('searches by hire ref and paginates by 25', function (): void {
    $source = blockerWorld();
    MerchantChargeDecision::factory()->count(26)->sequence(fn ($sequence): array => ['source_id' => $source->id, 'external_ref' => sprintf('H%04d', 5000 + $sequence->index)])->create();

    $component = Livewire::actingAs(userWithRole(Role::Billing))->test(PaymentLinks::class);
    expect($component->instance()->decisions->count())->toBe(25);

    $component->set('search', 'h5007')
        ->assertSee('H5007')
        ->assertDontSee('H5008');
});

it('is closed to users without blockers.resolve.merchant_charge', function (): void {
    $this->actingAs(userWithRole(Role::Viewer))->get(route('payment-links'))->assertForbidden();
});
