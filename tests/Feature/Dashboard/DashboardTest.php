<?php

declare(strict_types=1);

use App\Actions\Dashboard\LoadDashboard;
use App\Enums\BlockerType;
use App\Enums\Role;
use App\Enums\TaskKey;
use App\Livewire\Pages\Dashboard;
use App\Models\BillableItem;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\ItemBlocker;
use App\Models\Source;
use App\Settings\InvoicingSettings;
use App\Support\Operations\TaskRuns;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

describe('tile counts', function (): void {
    it('counts each tile from its own state', function (): void {
        BillableItem::factory()->blocked()->count(3)->create();
        BillableItem::factory()->queued()->count(2)->create();
        BillableItem::factory()->creatingDraft()->create();
        BillableItem::factory()->failed()->count(4)->create();
        BillableItem::factory()->draftCreated()->count(2)->create(['changed_after_draft_at' => now()]);
        BillableItem::factory()->draftCreated()->create();
        Invoice::factory()->draftCreated()->create(['total_mismatch_at' => now()]);
        Invoice::factory()->draftCreated()->count(2)->create(['vat_unexpected_at' => now()]);

        $counts = app(LoadDashboard::class)->handle()->counts;

        expect($counts)
            ->blocked->toBe(3)
            ->queued->toBe(2)
            ->creatingDraft->toBe(1)
            ->failed->toBe(4)
            ->changedAfterDraft->toBe(2)
            ->totalMismatch->toBe(1)
            ->unexpectedVat->toBe(2)
            ->draftsCreatedToday->toBe(3);
    });

    it('counts drafts created today by the Copenhagen day, not UTC', function (): void {
        $this->travelTo('2026-12-18 23:30:00');
        Invoice::factory()->draftCreated()->create(['draft_created_at' => '2026-12-18 22:59:00']);
        Invoice::factory()->draftCreated()->create(['draft_created_at' => '2026-12-18 23:01:00']);

        expect(app(LoadDashboard::class)->handle()->counts->draftsCreatedToday)->toBe(1);
    });
});

describe('caching', function (): void {
    it('reads the dashboard and the health back from a cache that stores no objects', function (): void {
        config(['cache.default' => 'file', 'cache.stores.file.path' => storage_path('framework/cache/test-'.Str::random(8))]);
        Cache::flush();
        Source::factory()->create(['name' => 'Late source', 'last_import_at' => now()->subHours(30)]);
        BillableItem::factory()->failed()->create();
        TaskRuns::record(TaskKey::Scheduler);

        $first = app(LoadDashboard::class)->handle();
        $cached = app(LoadDashboard::class)->handle();
        $health = app(App\Actions\Operations\CheckSystemHealth::class)->handle();
        $cachedHealth = app(App\Actions\Operations\CheckSystemHealth::class)->handle();
        Cache::flush();

        expect($cached)->toEqual($first)
            ->and($cached->counts->failed)->toBe(1)
            ->and(collect($cached->sources)->firstWhere('name', 'Late source')?->overdue)->toBeTrue()
            ->and($cachedHealth)->toEqual($health);
    });
});

describe('the page', function (): void {
    it('links every tile to its filtered list', function (): void {
        $this->actingAs(userWithRole(Role::Billing))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('hires', ['status' => 'attention']), false)
            ->assertSee(route('hires', ['status' => 'queued']), false)
            ->assertSee(route('hires', ['status' => 'failed']), false)
            ->assertSee(route('hires', ['status' => 'changed']), false)
            ->assertSee(route('invoices', ['tab' => 'mismatch']), false)
            ->assertSee(route('invoices', ['tab' => 'vat']), false);
    });

    it('says drafts are paused while automatic drafts are off', function (): void {
        app(InvoicingSettings::class)->fill(['auto_create_drafts' => false])->save();

        Livewire::actingAs(superAdmin())->test(Dashboard::class)->assertSee('Drafts paused');
    });

    it('warns when a source has not imported for longer than the setting', function (): void {
        Source::factory()->create(['name' => 'Late source', 'last_import_at' => now()->subHours(27)]);
        Source::factory()->create(['name' => 'Fresh source', 'last_import_at' => now()->subHours(2)]);

        Livewire::actingAs(superAdmin())->test(Dashboard::class)
            ->assertSee('No import from Late source for over 26 hours')
            ->assertDontSee('No import from Fresh source');
    });

    it('shows each source\'s latest finished import with its counts', function (): void {
        $source = Source::factory()->create(['last_import_at' => now()]);
        ImportBatch::factory()->completed()->for($source)->create(['received_count' => 5, 'accepted_count' => 4, 'rejected_count' => 1, 'finished_at' => now()->subDay()]);
        ImportBatch::factory()->completed()->for($source)->create(['received_count' => 9, 'accepted_count' => 9, 'rejected_count' => 0, 'checksum_match' => false]);
        ImportBatch::factory()->completed()->for($source)->create(['is_dry_run' => true, 'received_count' => 1]);

        Livewire::actingAs(superAdmin())->test(Dashboard::class)
            ->assertSee('9 received · 9 accepted · 0 rejected')
            ->assertSee('Checksum differs');
    });

    it('lists only the blockers the reader can fix', function (): void {
        ItemBlocker::factory()->ofType(BlockerType::CustomerNotLinked)->create();
        ItemBlocker::factory()->ofType(BlockerType::CurrencyNotEnabled)->create();
        ItemBlocker::factory()->ofType(BlockerType::PossibleDuplicateInvoice)->create();
        $blockerUrl = fn (BlockerType $type): string => e(route('hires', ['status' => 'attention', 'blocker' => $type->value]));

        Livewire::actingAs(userWithRole(Role::Billing))->test(Dashboard::class)
            ->assertSeeHtml($blockerUrl(BlockerType::CustomerNotLinked))
            ->assertDontSeeHtml($blockerUrl(BlockerType::CurrencyNotEnabled))
            ->assertDontSeeHtml($blockerUrl(BlockerType::PossibleDuplicateInvoice));

        Livewire::actingAs(superAdmin())->test(Dashboard::class)
            ->assertSeeHtml($blockerUrl(BlockerType::CurrencyNotEnabled))
            ->assertSeeHtml($blockerUrl(BlockerType::PossibleDuplicateInvoice));
    });

    it('shows the system\'s health to administrators only', function (): void {
        TaskRuns::record(TaskKey::Scheduler);

        Livewire::actingAs(superAdmin())->test(Dashboard::class)->assertSee('System health');
        Livewire::actingAs(userWithRole(Role::Billing))->test(Dashboard::class)->assertDontSee('System health');
    });

    it('warns when the scheduler heartbeat is older than ten minutes', function (): void {
        TaskRuns::record(TaskKey::Scheduler);
        $this->travel(11)->minutes();

        Livewire::actingAs(superAdmin())->test(Dashboard::class)->assertSee('Not running');
    });

    it('shows no hire data to a role without access to hires', function (): void {
        $role = Spatie\Permission\Models\Role::findOrCreate('Guest', 'web');
        $guest = App\Models\User::factory()->withTwoFactor()->create();
        $guest->assignRole($role);
        BillableItem::factory()->failed()->create();

        Livewire::actingAs($guest)->test(Dashboard::class)
            ->assertSee('Nothing to show here')
            ->assertDontSee('Needs attention');
    });
});
