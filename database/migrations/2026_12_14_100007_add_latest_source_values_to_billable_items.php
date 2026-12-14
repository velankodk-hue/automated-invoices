<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the source sent last, kept apart from the item's own payload_hash/amount_minor,
 * which stay frozen under a draft. Dedupes a change sent again after the draft and lets
 * get_sync_state report the amount the source last sent, so it isn't re-sent every run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billable_items', function (Blueprint $table): void {
            $table->char('latest_payload_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('payload_hash');
            $table->bigInteger('latest_amount_minor')->nullable()->after('amount_minor');
        });

        DB::table('billable_items')->update([
            'latest_payload_hash' => DB::raw('payload_hash'),
            'latest_amount_minor' => DB::raw('amount_minor'),
        ]);
    }

    public function down(): void
    {
        Schema::table('billable_items', function (Blueprint $table): void {
            $table->dropColumn(['latest_payload_hash', 'latest_amount_minor']);
        });
    }
};
