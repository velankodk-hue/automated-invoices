<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ProductStrategy;
use App\Enums\SourceChannel;
use App\Models\Source;
use Illuminate\Database\Seeder;

/**
 * The CDS source. Safe to run again in production: an existing row is never changed, so
 * what admins edit in Settings (cut-over date, importable statuses) survives.
 */
final class CdsSourceSeeder extends Seeder
{
    public const string KEY = 'cds';

    public function run(): void
    {
        Source::query()->firstOrCreate(['key' => self::KEY], [
            'name' => 'CDS',
            'channel' => SourceChannel::McpPush,
            'transformer' => \App\Ingestion\Transformers\CdsTransformer::class,
            'default_currency' => 'EUR',
            'importable_statuses' => ['Hire Complete'],
            'import_window_days' => 14,
            'product_strategy' => ProductStrategy::TripScope,
            // Set by an admin in Settings; until then the settings_incomplete blocker holds items.
            'cut_over_date' => null,
        ]);
    }
}
