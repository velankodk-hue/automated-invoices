<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service users: one per source (e.g. "cds-scheduler") that owns the source's MCP tokens.
 * They never sign in through the web and are never listed as people.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('service_source_id')->nullable()->unique()->after('is_active')->constrained('sources')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_source_id');
        });
    }
};
