<?php

declare(strict_types=1);

use App\Enums\AgreementStatus;
use App\Support\Database\Check;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('economic_agreements', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('agreement_number')->unique();
            $table->text('grant_token');
            $table->string('status', 32);
            $table->dateTime('verified_at', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->datetimes(6);
        });

        Check::in('economic_agreements', 'status', AgreementStatus::class);
    }

    public function down(): void
    {
        Schema::dropIfExists('economic_agreements');
    }
};
