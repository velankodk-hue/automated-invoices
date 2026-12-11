<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_clients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->string('external_code', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('name');
            $table->string('email')->nullable()->index();
            $table->string('phone', 64)->nullable();
            $table->text('address')->nullable();
            $table->string('registration_no', 64)->nullable();
            $table->boolean('is_adhoc')->default(false);
            $table->boolean('may_pay_by_link')->default(false);
            $table->boolean('is_excluded')->default(false);
            $table->json('raw_payload')->nullable();
            $table->dateTime('first_seen_at', 6);
            $table->dateTime('last_seen_at', 6);
            $table->datetimes(6);

            $table->unique(['source_id', 'external_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_clients');
    }
};
