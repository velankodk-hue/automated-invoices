<?php

declare(strict_types=1);

use App\Enums\ItemStatus;
use App\Enums\TripScope;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billable_items', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->charset('ascii')->collation('ascii_bin')->unique();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->string('external_ref', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('booking_ref', 64)->charset('ascii')->collation('ascii_bin')->nullable()->index();
            $table->foreignId('import_batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_client_id')->constrained()->restrictOnDelete();
            $table->string('status', 32);
            $table->string('status_in_source', 64);
            $table->string('service_type', 64)->nullable();
            $table->dateTime('service_started_at', 6)->index();
            $table->dateTime('service_ended_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->string('source_time_zone', 64)->nullable();
            $table->string('source_city', 128)->nullable();
            $table->text('pickup_address')->nullable();
            $table->text('dropoff_address')->nullable();
            $table->text('description')->nullable();
            $table->string('trip_scope', 32);
            $table->string('vehicle_type', 64)->nullable();
            $table->string('chauffeur_name')->nullable();
            $table->string('partner_name')->nullable();
            $table->string('client_reference')->nullable();
            $table->string('recipient_name')->nullable();
            $table->text('recipient_address')->nullable();
            $table->char('currency', 3)->charset('ascii')->collation('ascii_bin');
            $table->bigInteger('amount_minor')->nullable();
            $table->bigInteger('revenue_ex_tax_minor')->nullable();
            $table->bigInteger('cost_minor')->nullable();
            $table->json('payload');
            $table->char('payload_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('open_blocker_count')->default(0);
            $table->dateTime('changed_after_draft_at', 6)->nullable();
            $table->dateTime('excluded_at', 6)->nullable();
            $table->foreignId('excluded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('excluded_reason', 500)->nullable();
            $table->datetimes(6);

            $table->unique(['source_id', 'external_ref']);
            $table->index(['status', 'open_blocker_count']);
            $table->index(['source_client_id', 'status']);
        });

        Check::in('billable_items', 'status', ItemStatus::class);
        Check::in('billable_items', 'trip_scope', TripScope::class);
        Check::currency('billable_items');
        Check::add('billable_items', 'amount_minor', 'amount_minor IS NULL OR amount_minor >= 0');
        // An excluded item always says when; any other status never does.
        Check::add('billable_items', 'excluded', sprintf("(status = '%s') = (excluded_at IS NOT NULL)", ItemStatus::Excluded->value));
    }

    public function down(): void
    {
        Schema::dropIfExists('billable_items');
    }
};
