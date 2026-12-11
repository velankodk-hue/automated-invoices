<?php

declare(strict_types=1);

use App\Enums\ApiService;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('service', 32);
            $table->string('method', 10);
            // The path and query only, never a token.
            $table->string('endpoint', 2048);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('request_body')->nullable();
            $table->json('response_body')->nullable();
            $table->text('error')->nullable();
            $table->char('correlation_id', 36)->charset('ascii')->collation('ascii_bin')->nullable()->index();
            $table->nullableMorphs('loggable');
            // Indexed for the 180-day prune.
            $table->dateTime('created_at', 6)->index();

            $table->index(['service', 'created_at']);
        });

        Check::in('api_logs', 'service', ApiService::class);
    }

    public function down(): void
    {
        Schema::dropIfExists('api_logs');
    }
};
