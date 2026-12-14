<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The checksum result is fixed when a run finishes; storing it lets Imports list it
 * without summing every batch's payloads. Null until the run is finished.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->boolean('checksum_match')->nullable()->after('declared_total_minor');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->dropColumn('checksum_match');
        });
    }
};
