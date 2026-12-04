<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_gateway_profiles') && ! Schema::hasColumn('payment_gateway_profiles', 'encrypted_credentials')) {
            Schema::table('payment_gateway_profiles', function (Blueprint $table): void {
                $table->text('encrypted_credentials')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_gateway_profiles') && Schema::hasColumn('payment_gateway_profiles', 'encrypted_credentials')) {
            Schema::table('payment_gateway_profiles', function (Blueprint $table): void {
                $table->dropColumn('encrypted_credentials');
            });
        }
    }
};
