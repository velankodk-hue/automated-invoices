<?php

declare(strict_types=1);

use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_charge_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            // Keyed on the external ref, not the item, so it can be recorded before the import.
            $table->string('external_ref', 64)->charset('ascii')->collation('ascii_bin');
            $table->foreignId('billable_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('applies');
            $table->unsignedInteger('rate_bps');
            $table->dateTime('payment_link_sent_at', 6)->nullable();
            $table->string('provider')->nullable();
            $table->string('provider_reference')->nullable();
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at', 6);
            $table->text('note')->nullable();

            $table->unique(['source_id', 'external_ref']);
        });

        Check::add('merchant_charge_decisions', 'rate_bps', 'rate_bps <= 10000');
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_charge_decisions');
    }
};
