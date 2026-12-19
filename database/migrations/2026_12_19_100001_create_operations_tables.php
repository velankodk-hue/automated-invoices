<?php

declare(strict_types=1);

use App\Enums\AlertCondition;
use App\Enums\AlertDelivery;
use App\Enums\TaskKey;
use App\Enums\TaskRunStatus;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9 (operations):
 * - task_runs: one row per background task, its last run and result (scheduler heartbeat,
 *   queue heartbeats, nightly re-check, alert check, prune, redaction, backup).
 * - alerts: a condition that needs a person, per subject (a source, a hire, a queue…). One
 *   open alert per (condition, subject) through active_key, so a condition is reported once
 *   until it is resolved.
 * - user_alert_preferences: a person's own choice per condition; no row = the default.
 * - redacted_at on raw_records and billable_items: personal data in the payload was replaced
 *   (RetentionSettings), so a redaction run skips them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 48)->unique();
            $table->dateTime('last_started_at', 6)->nullable();
            $table->dateTime('last_finished_at', 6)->nullable();
            $table->string('last_status', 16)->nullable();
            $table->json('last_result')->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();
        });

        Check::in('task_runs', 'key', TaskKey::class);
        Check::in('task_runs', 'last_status', TaskRunStatus::class);

        Schema::create('alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('condition', 48);
            $table->string('subject_key', 100)->charset('ascii')->collation('ascii_bin');
            $table->json('context')->nullable();
            $table->dateTime('opened_at', 6);
            $table->dateTime('last_notified_at', 6)->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            // NULL once resolved, and NULLs don't collide: one open alert per (condition, subject).
            $table->string('active_key', 150)
                ->storedAs("IF(resolved_at IS NULL, CONCAT(`condition`, '|', subject_key), NULL)")
                ->unique();

            $table->index(['condition', 'resolved_at']);
            $table->index('resolved_at');
        });

        Check::in('alerts', 'condition', AlertCondition::class);

        Schema::create('user_alert_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('condition', 48);
            $table->string('delivery', 24);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['user_id', 'condition']);
        });

        Check::in('user_alert_preferences', 'condition', AlertCondition::class);
        Check::in('user_alert_preferences', 'delivery', AlertDelivery::class);

        Schema::table('raw_records', function (Blueprint $table): void {
            $table->dateTime('redacted_at', 6)->nullable()->after('received_at');
            $table->index(['redacted_at', 'received_at']);
        });

        Schema::table('billable_items', function (Blueprint $table): void {
            $table->dateTime('redacted_at', 6)->nullable();
            $table->index(['redacted_at', 'service_started_at']);
        });
    }

    public function down(): void
    {
        Schema::table('billable_items', function (Blueprint $table): void {
            $table->dropIndex(['redacted_at', 'service_started_at']);
            $table->dropColumn('redacted_at');
        });

        Schema::table('raw_records', function (Blueprint $table): void {
            $table->dropIndex(['redacted_at', 'received_at']);
            $table->dropColumn('redacted_at');
        });

        Schema::dropIfExists('user_alert_preferences');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('task_runs');
    }
};
