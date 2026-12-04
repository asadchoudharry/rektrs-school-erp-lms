<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_gateway_profiles', function (Blueprint $table): void {
            $table->text('encrypted_credentials')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_gateway_profiles', function (Blueprint $table): void {
            $table->dropColumn('encrypted_credentials');
        });
    }
};
