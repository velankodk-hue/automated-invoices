<?php

declare(strict_types=1);

use App\Enums\ImportBatchStatus;
use App\Enums\SourceChannel;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->string('channel', 32);
            $table->char('client_run_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('status', 32);
            $table->date('window_start')->nullable();
            $table->date('window_end')->nullable();
            $table->unsignedSmallInteger('batch_count')->default(1);
            $table->unsignedSmallInteger('batches_received')->default(0);
            $table->unsignedInteger('declared_row_count')->nullable();
            $table->bigInteger('declared_total_minor')->nullable();
            $table->unsignedInteger('received_count')->default(0);
            $table->unsignedInteger('accepted_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('changed_after_draft_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->string('file_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->char('file_checksum', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->boolean('is_dry_run')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('started_at', 6);
            $table->dateTime('finished_at', 6)->nullable();

            $table->unique(['source_id', 'client_run_id']);
            $table->unique(['source_id', 'file_checksum']);
        });

        Check::in('import_batches', 'channel', SourceChannel::class);
        Check::in('import_batches', 'status', ImportBatchStatus::class);
        Check::add('import_batches', 'batches_received', 'batches_received <= batch_count');
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
