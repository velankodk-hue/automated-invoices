<?php

declare(strict_types=1);

use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: "Disconnect" clears the grant token, so it becomes nullable (but a connected
 * agreement must have one), and api_logs keeps e-conomic's logId for support requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('economic_agreements', function (Blueprint $table): void {
            $table->text('grant_token')->nullable()->change();
        });

        Check::add('economic_agreements', 'connected_token', "`status` <> 'connected' OR `grant_token` IS NOT NULL");

        Schema::table('api_logs', function (Blueprint $table): void {
            // e-conomic's logId: quoting it lets their support find the request.
            $table->string('remote_log_id', 64)->nullable()->after('correlation_id');
        });
    }

    public function down(): void
    {
        // A disconnected agreement has no token, and invoices may still point at its row.
        throw_if(
            DB::table('economic_agreements')->whereNull('grant_token')->exists(),
            new RuntimeException('Reconnect or remove the disconnected e-conomic agreement before rolling back: grant_token cannot become NOT NULL.'),
        );

        Schema::table('api_logs', function (Blueprint $table): void {
            $table->dropColumn('remote_log_id');
        });

        DB::statement('ALTER TABLE `economic_agreements` DROP CHECK `economic_agreements_connected_token_check`');

        Schema::table('economic_agreements', function (Blueprint $table): void {
            $table->text('grant_token')->nullable(false)->change();
        });
    }
};
