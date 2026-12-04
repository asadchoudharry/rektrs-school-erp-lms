<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('communication_delivery_attempts', 'provider_credential_profile_id')) {
            return;
        }
        Schema::table('communication_delivery_attempts', function (Blueprint $table): void {
            $table->uuid('provider_credential_profile_id')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('communication_delivery_attempts', 'provider_credential_profile_id')) {
            Schema::table('communication_delivery_attempts', function (Blueprint $table): void {
                $table->dropColumn('provider_credential_profile_id');
            });
        }
    }
};
