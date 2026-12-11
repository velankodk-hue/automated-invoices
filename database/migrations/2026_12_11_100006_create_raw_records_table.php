<?php

declare(strict_types=1);

use App\Enums\RawRecordStatus;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('raw_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('row_number')->nullable();
            $table->string('external_ref', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->json('payload');
            $table->char('payload_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('status', 32);
            $table->json('errors')->nullable();
            $table->string('transformer_version', 32)->nullable();
            $table->foreignId('billable_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('received_at', 6);

            $table->index(['source_id', 'external_ref']);
            $table->index(['import_batch_id', 'status']);
        });

        Check::in('raw_records', 'status', RawRecordStatus::class);
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_records');
    }
};
