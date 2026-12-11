<?php

declare(strict_types=1);

use App\Enums\InvoiceLineKind;
use App\Enums\InvoiceStatus;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->charset('ascii')->collation('ascii_bin')->unique();
            // Unique: one invoice per billable item.
            $table->foreignId('billable_item_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('economic_agreement_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('economic_customer_number');
            $table->string('status', 32);
            $table->unsignedInteger('economic_draft_number')->nullable();
            $table->unsignedInteger('economic_booked_number')->nullable();
            $table->string('reference', 64)->charset('ascii')->collation('ascii_bin');
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->char('currency', 3)->charset('ascii')->collation('ascii_bin');
            $table->unsignedInteger('payment_terms_number');
            $table->unsignedInteger('vat_zone_number');
            $table->unsignedInteger('layout_number');
            $table->string('recipient_name');
            $table->text('recipient_address')->nullable();
            $table->string('heading')->nullable();
            $table->bigInteger('net_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('gross_minor');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->dateTime('last_attempt_at', 6)->nullable();
            $table->dateTime('draft_created_at', 6)->nullable();
            $table->datetimes(6);

            $table->unique(['economic_agreement_id', 'economic_draft_number']);
            $table->unique(['economic_agreement_id', 'economic_booked_number']);
        });

        Check::in('invoices', 'status', InvoiceStatus::class);
        Check::currency('invoices');
        Check::add('invoices', 'gross_minor', 'gross_minor = net_minor + vat_minor');

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_number');
            $table->string('kind', 32);
            $table->string('product_number', 32);
            $table->text('description');
            $table->decimal('quantity', 12, 2);
            $table->bigInteger('unit_net_price_minor');
            $table->unsignedInteger('discount_bps')->default(0);
            $table->bigInteger('total_net_minor');

            $table->unique(['invoice_id', 'line_number']);
        });

        Check::in('invoice_lines', 'kind', InvoiceLineKind::class);
        Check::add('invoice_lines', 'discount_bps', 'discount_bps <= 10000');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
