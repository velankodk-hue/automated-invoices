<?php

declare(strict_types=1);

use App\Actions\Ingest\RehashBillableItems;
use App\Support\PayloadHash;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Change detection moves from the raw payload hash to a hash of the transformed data
 * (CanonicalItemHash), so number formatting in the source (180.0000 / 180.0 / "180.00")
 * no longer makes a hire look changed. raw_records.payload_hash stays as it is.
 * The existing items are rehashed here, so the next run doesn't mark them all updated.
 *
 * MySQL commits every schema change on its own, so each step is guarded and the old
 * columns are dropped last: a run that fails halfway can simply be run again.
 * Pause Horizon while this runs: workers on the old code write the old columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('billable_items', 'data_hash')) {
            Schema::table('billable_items', function (Blueprint $table): void {
                $table->char('data_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('payload');
                $table->char('latest_data_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('data_hash');
            });
        }

        if (Schema::hasColumn('billable_items', 'payload_hash')) {
            // Placeholders that keep "has a latest value" (non-null) until the rehash below.
            DB::table('billable_items')->update([
                'data_hash' => DB::raw('payload_hash'),
                'latest_data_hash' => DB::raw('latest_payload_hash'),
            ]);
        }

        $counts = app(RehashBillableItems::class)->handle();

        if ($counts['untransformable'] > 0) {
            Log::warning('Rehash: some items no longer transform; the next record for each is treated as a change.', $counts);
        }

        Schema::table('billable_items', function (Blueprint $table): void {
            $table->char('data_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable(false)->change();
        });

        if (Schema::hasColumn('billable_items', 'payload_hash')) {
            Schema::table('billable_items', function (Blueprint $table): void {
                $table->dropColumn(['payload_hash', 'latest_payload_hash']);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('billable_items', 'payload_hash')) {
            Schema::table('billable_items', function (Blueprint $table): void {
                $table->char('payload_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('payload');
                $table->char('latest_payload_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('payload_hash');
            });
        }

        DB::table('billable_items')->select(['id', 'payload', 'latest_data_hash'])->orderBy('id')->each(function (object $item): void {
            /** @var array<array-key, mixed> $payload */
            $payload = json_decode((string) $item->payload, true, flags: JSON_THROW_ON_ERROR);
            $hash = PayloadHash::of($payload);

            // As before: the raw hash of the newest record that reached the item.
            $latest = DB::table('raw_records')
                ->where('billable_item_id', $item->id)
                ->whereIn('status', ['transformed', 'updated', 'duplicate', 'changed_after_draft', 'deferred'])
                ->orderByDesc('id')
                ->value('payload_hash');

            DB::table('billable_items')->where('id', $item->id)->update([
                'payload_hash' => $hash,
                'latest_payload_hash' => $item->latest_data_hash === null ? null : ($latest ?? $hash),
            ]);
        });

        Schema::table('billable_items', function (Blueprint $table): void {
            $table->char('payload_hash', 64)->charset('ascii')->collation('ascii_bin')->nullable(false)->change();
            $table->dropColumn(['data_hash', 'latest_data_hash']);
        });
    }
};
