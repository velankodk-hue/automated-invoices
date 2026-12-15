<?php

declare(strict_types=1);

use App\Enums\ExclusionKind;
use App\Enums\ItemStatus;
use App\Enums\ResolutionMethod;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7a, blocker engine:
 * - billable_items.exclusion_kind: who excluded the hire, so un-excluding a client re-includes
 *   only the hires the client flag excluded, never one a person excluded with the same words.
 * - item_locations.country_pinned: a country chosen for this hire only ("Remember for this
 *   address" off). Resolving never overwrites it; new locations from the source start unpinned.
 * - economic_agreements.currencies: the agreement's enabled currencies, stored (not a cache
 *   that expires), so the currency rule never blocks on a cold cache.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billable_items', function (Blueprint $table): void {
            $table->string('exclusion_kind', 32)->nullable()->after('excluded_reason');
            $table->dateTime('retry_required_at', 6)->nullable()->after('open_blocker_count');
        });

        DB::table('billable_items')->where('status', ItemStatus::Failed->value)->update(['retry_required_at' => now()]);

        // Before this phase only the client flag excluded hires without a person.
        DB::table('billable_items')->whereNotNull('excluded_at')->whereNull('excluded_by')->where('excluded_reason', 'client excluded')
            ->update(['exclusion_kind' => ExclusionKind::ClientExcluded->value]);
        DB::table('billable_items')->whereNotNull('excluded_at')->whereNull('exclusion_kind')
            ->update(['exclusion_kind' => ExclusionKind::Manual->value]);

        Check::in('billable_items', 'exclusion_kind', ExclusionKind::class);
        Check::add('billable_items', 'exclusion_pair', '(excluded_at IS NULL) = (exclusion_kind IS NULL)');

        Schema::table('item_locations', function (Blueprint $table): void {
            $table->boolean('country_pinned')->default(false)->after('country_confidence');
        });

        Check::add('item_locations', 'country_pinned', sprintf("country_pinned = 0 OR country_method = '%s'", ResolutionMethod::Manual->value));

        Schema::table('economic_agreements', function (Blueprint $table): void {
            $table->json('currencies')->nullable()->after('last_error');
            $table->dateTime('currencies_refreshed_at', 6)->nullable()->after('currencies');
        });
    }

    public function down(): void
    {
        foreach (['exclusion_kind', 'exclusion_pair'] as $check) {
            DB::statement(sprintf('ALTER TABLE `billable_items` DROP CHECK `billable_items_%s_check`', $check));
        }

        DB::statement('ALTER TABLE `item_locations` DROP CHECK `item_locations_country_pinned_check`');
        Schema::table('item_locations', fn (Blueprint $table) => $table->dropColumn('country_pinned'));
        Schema::table('billable_items', fn (Blueprint $table) => $table->dropColumn(['exclusion_kind', 'retry_required_at']));
        Schema::table('economic_agreements', fn (Blueprint $table) => $table->dropColumn(['currencies', 'currencies_refreshed_at']));
    }
};
