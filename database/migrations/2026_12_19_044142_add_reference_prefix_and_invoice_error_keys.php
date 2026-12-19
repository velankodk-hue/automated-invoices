<?php

declare(strict_types=1);

use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 review:
 * - sources.reference_prefix: hire refs are unique per source only, so a later source's refs
 *   get a prefix on the invoice ("{prefix}-{ref}"). CDS keeps none: its drafts carry the plain
 *   hire ref, as before.
 * - invoices.last_error_key / last_error_params: the error a person sees, stored as a
 *   translation key and its values so it shows in the reader's language; last_error keeps
 *   the English text for logs and searches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table): void {
            $table->string('reference_prefix', 10)->charset('ascii')->collation('ascii_bin')->nullable()->unique()->after('key');
        });

        // Letters and digits only, so the reference stays one word for e-conomic's filters.
        Check::add('sources', 'reference_prefix', "REGEXP_LIKE(`reference_prefix`, '^[A-Z0-9]{1,10}$', 'c')");

        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('last_error_key', 500)->nullable()->after('last_error');
            $table->json('last_error_params')->nullable()->after('last_error_key');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn(['last_error_key', 'last_error_params']);
        });

        DB::statement('ALTER TABLE `sources` DROP CHECK `sources_reference_prefix_check`');

        Schema::table('sources', function (Blueprint $table): void {
            $table->dropUnique(['reference_prefix']);
            $table->dropColumn('reference_prefix');
        });
    }
};
