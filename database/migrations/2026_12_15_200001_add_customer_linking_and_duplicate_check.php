<?php

declare(strict_types=1);

use App\Enums\EconomicInvoiceKind;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7b:
 * - source_clients.customer_candidates (+ checked/requested times): the e-conomic customers the
 *   lookup found. Kept on the client because the engine refreshes a blocker's context on every
 *   check; rule 7 copies them into its context.
 * - billable_items.duplicate_checked_at: the engine waits for the duplicate check inside the
 *   source's window.
 * - economic_invoice_texts: the duplicate-check index. e-conomic can't filter invoices by line
 *   text, and hand-made invoices carry the hire ref in a line, so the texts are fetched once and
 *   searched here. Only what the search needs; pruned once every source's window has passed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_clients', function (Blueprint $table): void {
            $table->json('customer_candidates')->nullable()->after('is_excluded');
            $table->dateTime('candidates_checked_at', 6)->nullable()->after('customer_candidates');
            $table->dateTime('candidates_requested_at', 6)->nullable()->after('candidates_checked_at');
        });

        Schema::table('billable_items', function (Blueprint $table): void {
            $table->dateTime('duplicate_checked_at', 6)->nullable()->after('retry_required_at');
        });

        Schema::create('economic_invoice_texts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('economic_agreement_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->unsignedBigInteger('invoice_number');
            $table->date('invoice_date');
            $table->unsignedBigInteger('customer_number')->nullable();
            $table->string('customer_name', 255)->nullable();
            $table->bigInteger('net_amount_minor');
            $table->char('currency', 3);
            $table->text('search_text');
            $table->dateTime('indexed_at', 6);

            $table->unique(['economic_agreement_id', 'kind', 'invoice_number'], 'economic_invoice_texts_invoice_unique');
            $table->index(['economic_agreement_id', 'invoice_date']);
        });

        Check::in('economic_invoice_texts', 'kind', EconomicInvoiceKind::class);
        Check::currency('economic_invoice_texts');
    }

    public function down(): void
    {
        Schema::dropIfExists('economic_invoice_texts');
        Schema::table('billable_items', fn (Blueprint $table) => $table->dropColumn('duplicate_checked_at'));
        Schema::table('source_clients', fn (Blueprint $table) => $table->dropColumn(['customer_candidates', 'candidates_checked_at', 'candidates_requested_at']));
    }
};
