<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who granted the shared e-conomic token, which signed-in user caused each API call,
 * and an index for the Activity list in Settings → Logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('economic_agreements', function (Blueprint $table): void {
            // The e-conomic user the grant token was created under, from GET /self.
            $table->string('granted_by_name')->nullable()->after('grant_token');
            $table->string('granted_by_email')->nullable()->after('granted_by_name');
        });

        Schema::table('api_logs', function (Blueprint $table): void {
            // Null for jobs and commands: nobody was signed in.
            $table->foreignId('user_id')->nullable()->after('remote_log_id')->constrained()->restrictOnDelete();
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->index(['log_name', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex(['log_name', 'created_at']);
        });

        Schema::table('api_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('economic_agreements', function (Blueprint $table): void {
            $table->dropColumn(['granted_by_name', 'granted_by_email']);
        });
    }
};
