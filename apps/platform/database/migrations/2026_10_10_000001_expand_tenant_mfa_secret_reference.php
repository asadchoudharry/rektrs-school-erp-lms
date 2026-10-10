<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Authenticated encryption output is longer than the old provider-reference limit.
        // Keep existing rows, tenant RLS policies and the entire onboarding history.
        Schema::table('mfa_enrollments', function (Blueprint $table): void {
            $table->text('secret_reference')->change();
        });
    }

    public function down(): void
    {
        // Shrink only if data fits; database must reject, never truncate secrets.
        Schema::table('mfa_enrollments', function (Blueprint $table): void {
            $table->string('secret_reference', 180)->change();
        });
    }
};
