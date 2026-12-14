<?php

declare(strict_types=1);

use App\Enums\RawRecordReason;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * batch_index makes a repeated MCP batch idempotent; reason_code tells filtered records
 * (status, cut-over) apart from data errors; status gains 'deferred' for changes that
 * arrive while a draft is being created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_records', function (Blueprint $table): void {
            $table->unsignedSmallInteger('batch_index')->nullable()->after('row_number');
            $table->string('reason_code', 32)->charset('ascii')->collation('ascii_bin')->nullable()->after('status');
            $table->index(['import_batch_id', 'batch_index']);
        });

        Check::in('raw_records', 'reason_code', RawRecordReason::class);

        DB::statement('ALTER TABLE `raw_records` DROP CHECK `raw_records_status_check`');
        Check::add('raw_records', 'status', "CAST(`status` AS BINARY) IN ('pending', 'transformed', 'duplicate', 'updated', 'changed_after_draft', 'rejected', 'deferred')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `raw_records` DROP CHECK `raw_records_status_check`');
        Check::add('raw_records', 'status', "CAST(`status` AS BINARY) IN ('pending', 'transformed', 'duplicate', 'updated', 'changed_after_draft', 'rejected')");
        DB::statement('ALTER TABLE `raw_records` DROP CHECK `raw_records_reason_code_check`');

        Schema::table('raw_records', function (Blueprint $table): void {
            $table->dropIndex(['import_batch_id', 'batch_index']);
            $table->dropColumn(['batch_index', 'reason_code']);
        });
    }
};
