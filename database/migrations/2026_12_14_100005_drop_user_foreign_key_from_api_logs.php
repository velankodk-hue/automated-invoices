<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * api_logs are written on their own connection so they survive a rolled-back transaction.
 * A foreign key to users would make that insert check (and wait on) rows the caller's
 * transaction may hold locked, so only the index stays. Users are never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_logs', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('api_logs', function (Blueprint $table): void {
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
};
