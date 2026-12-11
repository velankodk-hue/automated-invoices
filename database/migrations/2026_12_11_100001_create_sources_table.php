<?php

declare(strict_types=1);

use App\Enums\ProductStrategy;
use App\Enums\SourceChannel;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('name');
            $table->string('channel', 32);
            $table->string('transformer');
            $table->char('default_currency', 3)->charset('ascii')->collation('ascii_bin');
            $table->json('importable_statuses');
            $table->unsignedSmallInteger('import_window_days');
            // Nullable: the settings_incomplete blocker holds items until an admin sets it.
            $table->date('cut_over_date')->nullable();
            $table->string('product_strategy', 32);
            $table->json('product_config')->nullable();
            $table->text('config')->nullable();
            $table->date('duplicate_check_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_import_at', 6)->nullable();
            $table->datetimes(6);
        });

        Check::in('sources', 'channel', SourceChannel::class);
        Check::in('sources', 'product_strategy', ProductStrategy::class);
        Check::currency('sources', 'default_currency');
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};
