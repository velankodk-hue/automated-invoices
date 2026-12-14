<?php

declare(strict_types=1);

use App\Enums\CountrySource;
use App\Enums\ResolutionMethod;
use App\Enums\TripScopeMethod;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6, country detection:
 * - address_country_cache: how a country was found and with what text; resolver_version marks
 *   rule results so a changed resolver or changed reference data recomputes them (manual rows have none).
 * - item_locations: how each location's country was found, and how sure.
 * - billable_items: where the trip scope came from, and when it was last worked out
 *   (null = not yet, e.g. right after the locations changed).
 * - danish_postcodes: when the list was last imported.
 * - place_aliases: is_active, so an alias is switched off instead of deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('address_country_cache', function (Blueprint $table): void {
            $table->string('method', 32)->nullable()->after('source');
            $table->string('evidence')->nullable()->after('method');
            $table->string('resolver_version', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('provider');
        });

        // Rows from before this phase carry no version: mark them as outdated so the resolver
        // recomputes them, instead of failing the check. A future geocoder writes its own version.
        DB::table('address_country_cache')->where('source', '!=', CountrySource::Manual->value)->update(['resolver_version' => 'legacy']);

        Check::in('address_country_cache', 'method', ResolutionMethod::class);
        Check::add('address_country_cache', 'manual_version', sprintf("(source = '%s') = (resolver_version IS NULL)", CountrySource::Manual->value));

        Schema::table('item_locations', function (Blueprint $table): void {
            $table->string('country_method', 32)->nullable()->after('country_code');
            $table->unsignedTinyInteger('country_confidence')->nullable()->after('country_method');
        });

        // A country without a method can't come from before this phase, but if one does, drop it:
        // geo:resolve works it out again with its method.
        DB::table('item_locations')->whereNotNull('country_code')->update(['country_code' => null]);

        Check::in('item_locations', 'country_method', ResolutionMethod::class);
        Check::add('item_locations', 'country_pair', '(country_code IS NULL) = (country_method IS NULL) AND (country_code IS NULL) = (country_confidence IS NULL)');
        Check::add('item_locations', 'country_confidence', 'country_confidence <= 100');

        Schema::table('billable_items', function (Blueprint $table): void {
            $table->string('trip_scope_method', 32)->nullable()->after('trip_scope');
            $table->dateTime('trip_scope_resolved_at', 6)->nullable()->after('trip_scope_method');
        });

        Check::in('billable_items', 'trip_scope_method', TripScopeMethod::class);

        Schema::table('danish_postcodes', function (Blueprint $table): void {
            $table->dateTime('imported_at', 6)->nullable();
        });

        Schema::table('place_aliases', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('place_aliases', fn (Blueprint $table) => $table->dropColumn('is_active'));
        Schema::table('danish_postcodes', fn (Blueprint $table) => $table->dropColumn('imported_at'));

        foreach ([
            'billable_items' => ['trip_scope_method'],
            'item_locations' => ['country_method', 'country_pair', 'country_confidence'],
            'address_country_cache' => ['method', 'manual_version'],
        ] as $table => $checks) {
            foreach ($checks as $check) {
                DB::statement(sprintf('ALTER TABLE `%s` DROP CHECK `%s_%s_check`', $table, $table, $check));
            }
        }

        Schema::table('billable_items', fn (Blueprint $table) => $table->dropColumn(['trip_scope_method', 'trip_scope_resolved_at']));
        Schema::table('item_locations', fn (Blueprint $table) => $table->dropColumn(['country_method', 'country_confidence']));
        Schema::table('address_country_cache', fn (Blueprint $table) => $table->dropColumn(['method', 'evidence', 'resolver_version']));
    }
};
