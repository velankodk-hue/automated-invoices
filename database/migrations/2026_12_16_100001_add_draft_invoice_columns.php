<?php

declare(strict_types=1);

use App\Enums\ConfigSource;
use App\Enums\RawRecordReason;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8, draft invoices:
 * - invoices: the data hash the draft was built from (pending updates and reverts compare it),
 *   our expected net and the flags for e-conomic totals that differ from ours or carry VAT,
 *   where payment terms, layout and VAT zone came from (customer or default), the recipient's
 *   structured address and the "changed after draft" review.
 * - billable_items: the ad hoc recipient's address in e-conomic's fields (street, zip, city,
 *   country) instead of one text; existing text moves into street.
 * - raw_records.reason_code gains `reverted`.
 * Field lengths follow e-conomic's draft schema: address 250, zip 50, city 250 (the country
 * is sent as its name, at most 50).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->char('data_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('reference');
            $table->string('customer_name')->nullable()->after('economic_customer_number');
            $table->string('payment_terms_source', 16)->nullable()->after('payment_terms_number');
            $table->string('layout_source', 16)->nullable()->after('layout_number');
            $table->string('vat_zone_source', 16)->nullable()->after('vat_zone_number');
            $table->string('recipient_street', 250)->nullable()->after('recipient_name');
            $table->string('recipient_zip', 50)->nullable()->after('recipient_street');
            $table->string('recipient_city', 250)->nullable()->after('recipient_zip');
            $table->char('recipient_country_code', 2)->charset('ascii')->collation('ascii_bin')->nullable()->after('recipient_city');
            $table->bigInteger('expected_net_minor')->default(0)->after('gross_minor');
            $table->dateTime('total_mismatch_at', 6)->nullable()->after('expected_net_minor');
            $table->dateTime('vat_unexpected_at', 6)->nullable()->after('total_mismatch_at');
            $table->dateTime('change_reviewed_at', 6)->nullable()->after('draft_created_at');
            $table->foreignId('change_reviewed_by')->nullable()->after('change_reviewed_at')->constrained('users')->restrictOnDelete();
            $table->text('change_review_note')->nullable()->after('change_reviewed_by');
            $table->index(['status', 'created_at']);
        });

        DB::table('invoices')->whereNotNull('recipient_address')->where('recipient_address', '!=', '')
            ->update(['recipient_street' => DB::raw('LEFT(TRIM(REPLACE(REPLACE(recipient_address, "\r", ""), "\n", ", ")), 250)')]);
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('recipient_address'));

        foreach (['payment_terms_source', 'layout_source', 'vat_zone_source'] as $column) {
            Check::in('invoices', $column, ConfigSource::class);
        }

        Check::add('invoices', 'change_review_pair', '(change_reviewed_at IS NULL) = (change_reviewed_by IS NULL)');

        Schema::table('billable_items', function (Blueprint $table): void {
            $table->string('recipient_street', 250)->nullable()->after('recipient_name');
            $table->string('recipient_zip', 50)->nullable()->after('recipient_street');
            $table->string('recipient_city', 250)->nullable()->after('recipient_zip');
            $table->char('recipient_country_code', 2)->charset('ascii')->collation('ascii_bin')->nullable()->after('recipient_city');
        });

        DB::table('billable_items')->whereNotNull('recipient_address')->where('recipient_address', '!=', '')
            ->update(['recipient_street' => DB::raw('LEFT(TRIM(REPLACE(REPLACE(recipient_address, "\r", ""), "\n", ", ")), 250)')]);

        Schema::table('billable_items', fn (Blueprint $table) => $table->dropColumn('recipient_address'));

        DB::statement('ALTER TABLE `raw_records` DROP CHECK `raw_records_reason_code_check`');
        Check::in('raw_records', 'reason_code', RawRecordReason::class);
    }

    /**
     * Back to one address text (street only: zip, city and country are lost) and `reverted`
     * reasons become `superseded`.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE `raw_records` DROP CHECK `raw_records_reason_code_check`');
        DB::table('raw_records')->where('reason_code', RawRecordReason::Reverted->value)->update(['reason_code' => RawRecordReason::Superseded->value]);
        Check::in('raw_records', 'reason_code', RawRecordReason::class);

        Schema::table('billable_items', fn (Blueprint $table) => $table->text('recipient_address')->nullable()->after('recipient_name'));
        DB::table('billable_items')->whereNotNull('recipient_street')->update(['recipient_address' => DB::raw('recipient_street')]);
        Schema::table('billable_items', fn (Blueprint $table) => $table->dropColumn(['recipient_street', 'recipient_zip', 'recipient_city', 'recipient_country_code']));

        foreach (['payment_terms_source', 'layout_source', 'vat_zone_source', 'change_review_pair'] as $check) {
            DB::statement(sprintf('ALTER TABLE `invoices` DROP CHECK `invoices_%s_check`', $check));
        }

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('change_reviewed_by');
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn([
                'data_hash', 'customer_name', 'payment_terms_source', 'layout_source', 'vat_zone_source', 'recipient_street',
                'recipient_zip', 'recipient_city', 'recipient_country_code', 'expected_net_minor', 'total_mismatch_at',
                'vat_unexpected_at', 'change_reviewed_at', 'change_review_note',
            ]);
            $table->text('recipient_address')->nullable()->after('recipient_name');
        });
    }
};
