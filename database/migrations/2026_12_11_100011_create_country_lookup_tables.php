<?php

declare(strict_types=1);

use App\Enums\CountrySource;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference data for country detection (docs/database-schema.md §3.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('address_country_cache', function (Blueprint $table): void {
            $table->id();
            $table->char('address_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->text('normalized_address');
            $table->char('country_code', 2)->charset('ascii')->collation('ascii_bin');
            $table->string('source', 32);
            $table->unsignedTinyInteger('confidence');
            $table->string('provider', 64)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->datetimes(6);
        });

        Check::in('address_country_cache', 'source', CountrySource::class);
        Check::add('address_country_cache', 'confidence', 'confidence <= 100');

        Schema::create('danish_postcodes', function (Blueprint $table): void {
            $table->id();
            $table->char('postcode', 4)->charset('ascii')->collation('ascii_bin');
            $table->string('town', 128);
            $table->string('town_normalized', 128);

            $table->unique(['postcode', 'town_normalized']);
        });

        Schema::create('place_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('alias_normalized', 128)->unique();
            $table->char('country_code', 2)->charset('ascii')->collation('ascii_bin');
            $table->string('note')->nullable();
            $table->datetimes(6);
        });

        Schema::create('city_countries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->string('city_normalized', 128);
            $table->char('country_code', 2)->charset('ascii')->collation('ascii_bin');

            $table->unique(['source_id', 'city_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('city_countries');
        Schema::dropIfExists('place_aliases');
        Schema::dropIfExists('danish_postcodes');
        Schema::dropIfExists('address_country_cache');
    }
};
