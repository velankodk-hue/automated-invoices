<?php

declare(strict_types=1);

use App\Enums\BlockerKind;
use App\Enums\BlockerResolution;
use App\Enums\BlockerType;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_blockers', function (Blueprint $table): void {
            $table->id();
            // Restrict, not the schema's cascade: MySQL forbids CASCADE on a base column of a
            // stored generated column (open_key). Items are financial records and never deleted.
            $table->foreignId('billable_item_id')->constrained()->restrictOnDelete();
            $table->string('type', 48);
            $table->string('kind', 16);
            $table->string('field', 128)->nullable();
            $table->string('message_key', 191);
            $table->json('message_params')->nullable();
            $table->json('context')->nullable();
            $table->dateTime('detected_at', 6);
            $table->dateTime('resolved_at', 6)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('resolution', 32)->nullable();
            $table->text('resolution_note')->nullable();
            // One open blocker per (item, type, field): NULL once resolved, and NULLs don't collide.
            $table->string('open_key', 200)
                ->storedAs("IF(resolved_at IS NULL, CONCAT(billable_item_id, ':', type, ':', IFNULL(field, '')), NULL)")
                ->unique();

            $table->index(['resolved_at', 'type']);
            $table->index(['billable_item_id', 'resolved_at']);
        });

        Check::in('item_blockers', 'type', BlockerType::class);
        Check::in('item_blockers', 'kind', BlockerKind::class);
        Check::in('item_blockers', 'resolution', BlockerResolution::class);
        // A resolution without resolved_at would still count as open in open_key.
        Check::add('item_blockers', 'resolved', '(resolved_at IS NULL) = (resolution IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('item_blockers');
    }
};
