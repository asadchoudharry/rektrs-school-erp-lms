<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communication_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('provider_profile_id')->nullable();
            $table->uuid('provider_secret_reference_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('communication_delivery_attempts', function (Blueprint $table): void {
            $table->dropColumn(['provider_profile_id', 'provider_secret_reference_id']);
        });
    }
};
