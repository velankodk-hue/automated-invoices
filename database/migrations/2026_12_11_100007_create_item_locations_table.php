<?php

declare(strict_types=1);

use App\Enums\LocationRole;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billable_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('role', 16);
            $table->text('address');
            $table->char('address_hash', 64)->charset('ascii')->collation('ascii_bin')->index();
            $table->boolean('is_placeholder');
            $table->char('country_code', 2)->charset('ascii')->collation('ascii_bin')->nullable();

            $table->unique(['billable_item_id', 'sequence']);
        });

        Check::in('item_locations', 'role', LocationRole::class);
    }

    public function down(): void
    {
        Schema::dropIfExists('item_locations');
    }
};
