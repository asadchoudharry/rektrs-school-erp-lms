<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Expand in place; preserve verified enrollments, RLS and all school data.
        Schema::table('mfa_enrollments', function (Blueprint $table): void {
            $table->unsignedBigInteger('last_used_login_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mfa_enrollments', function (Blueprint $table): void {
            $table->dropColumn('last_used_login_step');
        });
    }
};
