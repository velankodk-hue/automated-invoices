<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * service_time_tbc: the source said the pickup time is a placeholder (CDS pickup_time_tbc).
 * pending_update_at: a changed record arrived while the draft was being created; it waits
 * as a deferred raw record until ApplyPendingUpdate runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billable_items', function (Blueprint $table): void {
            $table->boolean('service_time_tbc')->default(false)->after('service_started_at');
            $table->dateTime('pending_update_at', 6)->nullable()->after('changed_after_draft_at');
        });
    }

    public function down(): void
    {
        Schema::table('billable_items', function (Blueprint $table): void {
            $table->dropColumn(['service_time_tbc', 'pending_update_at']);
        });
    }
};
