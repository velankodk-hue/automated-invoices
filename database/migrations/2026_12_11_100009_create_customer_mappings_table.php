<?php

declare(strict_types=1);

use App\Enums\MatchMethod;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_client_id')->constrained()->restrictOnDelete();
            $table->foreignId('economic_agreement_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('economic_customer_number');
            $table->string('economic_customer_name');
            $table->string('match_method', 32);
            $table->foreignId('linked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('linked_at', 6);
            $table->dateTime('invalidated_at', 6)->nullable();
            $table->text('invalidated_reason')->nullable();
            // One active link per (client, agreement): NULL once invalidated.
            $table->string('active_key', 64)
                ->storedAs("IF(invalidated_at IS NULL, CONCAT(source_client_id, ':', economic_agreement_id), NULL)")
                ->unique();
        });

        Check::in('customer_mappings', 'match_method', MatchMethod::class);
        Check::add('customer_mappings', 'invalidated', '(invalidated_at IS NULL) = (invalidated_reason IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_mappings');
    }
};
